<?php

namespace App\Filament\Resources\ApplicationResource\Pages;

use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Exceptions\WorkflowException;
use App\Filament\Resources\ApplicationResource;
use App\Models\Application;
use App\Services\ApplicationWorkflow;
use Closure;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * @property Application $record
 */
class ViewApplication extends ViewRecord
{
    protected static string $resource = ApplicationResource::class;

    /**
     * Résolution hors du périmètre de la liste : une candidature d'un autre secteur existe bien,
     * c'est la policy `view` qui renvoie 403 (et non un 404 trompeur).
     */
    protected function resolveRecord(int|string $key): Application
    {
        return Application::query()->with(['user', 'jobPost.sector'])->findOrFail($key);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->record->user->name;
    }

    public function getBreadcrumbs(): array
    {
        return [
            ApplicationResource::getUrl() => 'Candidatures',
            $this->record->user->name,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->firstOpinionAction(),
            $this->acceptAction(),
            $this->rejectAction(),
        ];
    }

    protected function firstOpinionAction(): Actions\Action
    {
        return Actions\Action::make('firstOpinion')
            ->label('Donner mon premier avis')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->color('gray')
            ->visible(fn () => $this->can('giveFirstOpinion'))
            ->modalHeading('Premier avis sur le dossier')
            ->fillForm(fn () => $this->opinionFormData(OpinionType::First))
            ->form($this->opinionForm())
            ->action(fn (array $data) => $this->run(
                fn (ApplicationWorkflow $workflow) => $workflow->giveFirstOpinion($this->record, auth()->user(), OpinionValue::from($data['value']), $data['comment']),
                'Premier avis enregistré',
            ));
    }

    protected function acceptAction(): Actions\Action
    {
        return Actions\Action::make('accept')
            ->label('Accepter')
            ->icon('heroicon-o-check')
            ->color('success')
            ->visible(fn () => $this->can('decide'))
            ->requiresConfirmation()
            ->modalHeading('Accepter la candidature ?')
            ->modalDescription('Le candidat est prévenu et vous pourrez lui proposer un entretien.')
            ->action(fn () => $this->run(
                fn (ApplicationWorkflow $workflow) => $workflow->accept($this->record, auth()->user()),
                'Candidature acceptée',
            ));
    }

    protected function rejectAction(): Actions\Action
    {
        return Actions\Action::make('reject')
            ->label('Refuser')
            ->icon('heroicon-o-x-mark')
            ->color('danger')
            ->visible(fn () => $this->can('decide'))
            ->modalHeading('Refuser la candidature')
            ->modalSubmitActionLabel('Refuser')
            ->form([
                Forms\Components\Textarea::make('reason')
                    ->label('Motif du refus')
                    ->helperText('Communiqué au candidat.')
                    ->required()
                    ->rows(4)
                    ->maxLength(2000),
            ])
            ->action(fn (array $data) => $this->run(
                fn (ApplicationWorkflow $workflow) => $workflow->reject($this->record, auth()->user(), $data['reason']),
                'Candidature refusée',
            ));
    }

    /**
     * @return list<Forms\Components\Component>
     */
    protected function opinionForm(): array
    {
        return [
            Forms\Components\Select::make('value')
                ->label('Avis')
                ->options(OpinionValue::class)
                ->native(false)
                ->required(),
            Forms\Components\Textarea::make('comment')
                ->label('Commentaire')
                ->required()
                ->rows(4)
                ->maxLength(5000),
        ];
    }

    /**
     * @return array{value?: string, comment?: string}
     */
    protected function opinionFormData(OpinionType $type): array
    {
        $opinion = $this->record->opinions()->where('user_id', auth()->id())->where('type', $type)->first();

        return $opinion ? ['value' => $opinion->value->value, 'comment' => $opinion->comment] : [];
    }

    protected function can(string $ability): bool
    {
        return auth()->user()->can($ability, $this->record);
    }

    /**
     * Exécute une transition du workflow et affiche le résultat ; les erreurs métier deviennent une notification.
     */
    protected function run(Closure $callback, string $successTitle): void
    {
        try {
            app()->call($callback);
        } catch (WorkflowException $e) {
            Notification::make()->danger()->title('Action impossible')->body($e->getMessage())->send();

            return;
        }

        $this->record->refresh();
        Notification::make()->success()->title($successTitle)->send();
    }
}
