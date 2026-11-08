<?php

namespace App\Filament\Resources\ApplicationResource\Pages;

use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Exceptions\WorkflowException;
use App\Filament\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use Carbon\CarbonImmutable;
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
            $this->proposeInterviewAction(),
            $this->acceptCounterProposalAction(),
            $this->refuseCounterProposalAction(),
            $this->openInterviewAction(),
            $this->interviewOpinionAction(),
            $this->hrOpinionAction(),
            $this->validateAction(),
        ];
    }

    protected function openInterviewAction(): Actions\Action
    {
        return Actions\Action::make('openInterview')
            ->label(fn () => $this->can('writeReport') ? 'Rédiger le compte-rendu' : 'Page entretien')
            ->icon('heroicon-o-document-text')
            ->color('gray')
            ->visible(fn () => $this->record->interview?->confirmed_slot_id !== null)
            ->url(fn () => ApplicationResource::getUrl('interview', ['record' => $this->record]));
    }

    protected function interviewOpinionAction(): Actions\Action
    {
        return Actions\Action::make('interviewOpinion')
            ->label('Donner mon avis')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->color('gray')
            ->visible(fn () => $this->can('giveInterviewOpinion'))
            ->modalHeading("Mon avis d'entretien")
            ->fillForm(fn () => $this->opinionFormData(OpinionType::Interview))
            ->form($this->opinionForm())
            ->action(fn (array $data) => $this->run(
                fn (ApplicationWorkflow $workflow) => $workflow->giveInterviewOpinion($this->record, auth()->user(), OpinionValue::from($data['value']), $data['comment']),
                'Avis enregistré',
            ));
    }

    protected function hrOpinionAction(): Actions\Action
    {
        return Actions\Action::make('hrOpinion')
            ->label('Donner mon avis (DRH)')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->color('gray')
            ->visible(fn () => $this->can('giveHrOpinion'))
            ->modalHeading('Avis DRH')
            ->modalDescription('Après lecture du compte-rendu et des avis. Obligatoire avant la validation.')
            ->fillForm(fn () => $this->opinionFormData(OpinionType::Hr))
            ->form($this->opinionForm())
            ->action(fn (array $data) => $this->run(
                fn (ApplicationWorkflow $workflow) => $workflow->giveHrOpinion($this->record, auth()->user(), OpinionValue::from($data['value']), $data['comment']),
                'Avis DRH enregistré',
            ));
    }

    protected function validateAction(): Actions\Action
    {
        return Actions\Action::make('validate')
            ->label('Valider la décision (DRH)')
            ->icon('heroicon-o-check-badge')
            ->visible(fn () => $this->can('validate'))
            ->modalHeading('Décision finale')
            ->modalDescription(fn () => 'Places restantes sur l\'offre : '.$this->record->jobPost->positions_count.'. Un recrutement consomme une place ; l\'offre se ferme à 0.')
            ->modalSubmitActionLabel('Valider')
            ->form([
                Forms\Components\ToggleButtons::make('decision')
                    ->label('Décision')
                    ->options(['hired' => 'Recruter', 'not_retained' => 'Non retenu'])
                    ->colors(['hired' => 'success', 'not_retained' => 'danger'])
                    ->icons(['hired' => 'heroicon-o-check', 'not_retained' => 'heroicon-o-x-mark'])
                    ->inline()
                    ->required(),
            ])
            ->action(fn (array $data) => $this->run(
                fn (ApplicationWorkflow $workflow) => $workflow->validateRecruitment($this->record, auth()->user(), $data['decision'] === 'hired'),
                'Décision enregistrée',
            ));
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

    protected function proposeInterviewAction(): Actions\Action
    {
        return Actions\Action::make('proposeInterview')
            ->label('Proposer un entretien')
            ->icon('heroicon-o-calendar-days')
            ->visible(fn () => $this->can('proposeInterview'))
            ->modalHeading('Proposer un entretien')
            ->modalSubmitActionLabel('Envoyer la proposition')
            ->fillForm(fn () => [
                'participants' => [auth()->id()],
                'duration_minutes' => 45,
                'location_or_link' => $this->record->interview?->location_or_link,
            ])
            ->form([
                ...$this->slotFields(),
                Forms\Components\TextInput::make('location_or_link')
                    ->label('Lieu ou lien visio')
                    ->placeholder('Salon vocal Discord, lien Meet, adresse…')
                    ->maxLength(255),
                Forms\Components\Select::make('participants')
                    ->label('Participants')
                    ->multiple()
                    ->required()
                    ->options(fn () => User::query()->interviewers()->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->preload(),
            ])
            ->action(fn (array $data) => $this->run(
                fn (ApplicationWorkflow $workflow) => $workflow->proposeInterview(
                    $this->record,
                    auth()->user(),
                    CarbonImmutable::parse($data['starts_at']),
                    (int) $data['duration_minutes'],
                    $data['location_or_link'] ?? null,
                    array_map('intval', $data['participants']),
                ),
                'Entretien proposé au candidat',
            ));
    }

    protected function acceptCounterProposalAction(): Actions\Action
    {
        return Actions\Action::make('acceptCounterProposal')
            ->label("Accepter l'horaire")
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn () => $this->can('respondToCounterProposal'))
            ->requiresConfirmation()
            ->modalHeading("Accepter l'horaire du candidat ?")
            ->modalDescription(fn () => 'Créneau proposé : '.$this->record->interview?->pendingSlot?->longLabel())
            ->action(fn () => $this->run(
                fn (ApplicationWorkflow $workflow) => $workflow->acceptCounterProposal($this->record, auth()->user()),
                'Entretien confirmé',
            ));
    }

    protected function refuseCounterProposalAction(): Actions\Action
    {
        return Actions\Action::make('refuseCounterProposal')
            ->label("Refuser l'horaire")
            ->icon('heroicon-o-arrow-path')
            ->color('danger')
            ->visible(fn () => $this->can('respondToCounterProposal'))
            ->modalHeading("Refuser l'horaire et proposer un nouveau créneau")
            ->modalDescription(fn () => 'Horaire du candidat : '.$this->record->interview?->pendingSlot?->longLabel())
            ->fillForm(fn () => ['duration_minutes' => $this->record->interview?->pendingSlot?->duration_minutes ?? 45])
            ->form([
                Forms\Components\Textarea::make('reason')
                    ->label('Motif du refus')
                    ->helperText('Communiqué au candidat.')
                    ->required()
                    ->rows(3)
                    ->maxLength(2000),
                ...$this->slotFields(),
            ])
            ->action(fn (array $data) => $this->run(
                fn (ApplicationWorkflow $workflow) => $workflow->refuseCounterProposal(
                    $this->record,
                    auth()->user(),
                    $data['reason'],
                    CarbonImmutable::parse($data['starts_at']),
                    (int) $data['duration_minutes'],
                ),
                'Nouveau créneau proposé au candidat',
            ));
    }

    /**
     * @return list<Forms\Components\Component>
     */
    protected function slotFields(): array
    {
        return [
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\DateTimePicker::make('starts_at')
                    ->label('Date et heure')
                    ->required()
                    ->seconds(false)
                    ->minutesStep(5)
                    ->native(false)
                    ->displayFormat('d/m/Y H:i')
                    ->after('now'),
                Forms\Components\Select::make('duration_minutes')
                    ->label('Durée')
                    ->options([20 => '20 min', 30 => '30 min', 45 => '45 min', 60 => '1 h', 90 => '1 h 30', 120 => '2 h'])
                    ->required()
                    ->native(false),
            ]),
        ];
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
