<?php

namespace App\Filament\Resources\ApplicationResource\Pages;

use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Exceptions\WorkflowException;
use App\Filament\Resources\ApplicationResource;
use App\Models\Application;
use App\Services\ApplicationWorkflow;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

/**
 * Page « Entretien » : compte-rendu (sauvegarde automatique toutes les 10 s) et avis des participants.
 * Jamais accessible au candidat (panel réservé à l'équipe + policy `view`).
 *
 * @property Application $record
 * @property Form $form
 */
class ManageInterview extends Page implements HasForms
{
    use InteractsWithForms;
    use InteractsWithRecord;

    protected static string $resource = ApplicationResource::class;

    protected static string $view = 'filament.applications.manage-interview';

    /** @var array{report?: string|null} */
    public ?array $data = [];

    public ?string $lastSavedAt = null;

    public ?string $savedReport = null;

    public function mount(int|string $record): void
    {
        $this->record = Application::with(['user', 'jobPost.sector', 'interview.participants', 'interview.confirmedSlot'])->findOrFail($record);

        abort_unless(auth()->user()->can('view', $this->record), 403);
        abort_if($this->record->interview === null, 404);

        $this->savedReport = $this->record->interview->report;
        $this->form->fill(['report' => $this->savedReport]);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Entretien — '.$this->record->user->name;
    }

    public function getBreadcrumbs(): array
    {
        return [
            ApplicationResource::getUrl() => 'Candidatures',
            ApplicationResource::getUrl('view', ['record' => $this->record]) => $this->record->user->name,
            'Entretien',
        ];
    }

    public function canWrite(): bool
    {
        return auth()->user()->can('writeReport', $this->record);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\RichEditor::make('report')
                    ->label('Compte-rendu')
                    ->helperText('Déroulement, questions posées, réponses, remarques. Jamais visible par le candidat.')
                    ->toolbarButtons(['h2', 'h3', 'bold', 'italic', 'bulletList', 'orderedList', 'blockquote', 'codeBlock', 'link', 'undo', 'redo'])
                    ->placeholder("14:00 — Présentation du poste et de l'équipe…")
                    ->extraInputAttributes(['style' => 'min-height: 24rem'])
                    ->disabled(fn () => ! $this->canWrite()),
            ])
            ->statePath('data');
    }

    /** Appelé par wire:poll toutes les 10 s : n'écrit que si le texte a changé. */
    public function autosave(ApplicationWorkflow $workflow): void
    {
        if (! $this->canWrite()) {
            return;
        }

        $report = $this->data['report'] ?? null;
        if ($report === $this->savedReport) {
            return;
        }

        $workflow->saveReportDraft($this->record, auth()->user(), $report);
        $this->savedReport = $report;
        $this->lastSavedAt = Carbon::now()->format('H:i:s');
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('back')
                ->label('Fiche candidature')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn () => ApplicationResource::getUrl('view', ['record' => $this->record])),
            Actions\Action::make('interviewOpinion')
                ->label('Donner mon avis')
                ->icon('heroicon-o-chat-bubble-left-ellipsis')
                ->color('gray')
                ->visible(fn () => auth()->user()->can('giveInterviewOpinion', $this->record))
                ->fillForm(function () {
                    $opinion = $this->record->opinions()->where('user_id', auth()->id())->where('type', OpinionType::Interview)->first();

                    return $opinion ? ['value' => $opinion->value->value, 'comment' => $opinion->comment] : [];
                })
                ->form([
                    Forms\Components\Select::make('value')->label('Avis')->options(OpinionValue::class)->native(false)->required(),
                    Forms\Components\Textarea::make('comment')->label('Commentaire')->required()->rows(4)->maxLength(5000),
                ])
                ->action(function (array $data, ApplicationWorkflow $workflow) {
                    $this->attempt(fn () => $workflow->giveInterviewOpinion($this->record, auth()->user(), OpinionValue::from($data['value']), $data['comment']), 'Avis enregistré');
                }),
            Actions\Action::make('finalize')
                ->label('Finaliser le compte-rendu')
                ->icon('heroicon-o-lock-closed')
                ->visible(fn () => $this->canWrite())
                ->requiresConfirmation()
                ->modalHeading('Finaliser le compte-rendu ?')
                ->modalDescription("Le compte-rendu ne sera plus modifiable et l'entretien passera à « réalisé ».")
                ->action(function (ApplicationWorkflow $workflow) {
                    $this->attempt(function () use ($workflow) {
                        $workflow->finalizeReport($this->record, auth()->user(), $this->form->getState()['report'] ?? null);
                        $this->savedReport = $this->record->interview->report;
                    }, 'Compte-rendu finalisé');
                }),
        ];
    }

    protected function attempt(\Closure $callback, string $successTitle): void
    {
        try {
            $callback();
        } catch (WorkflowException $e) {
            Notification::make()->danger()->title('Action impossible')->body($e->getMessage())->send();

            return;
        }

        $this->record->refresh()->load('interview');
        Notification::make()->success()->title($successTitle)->send();
    }
}
