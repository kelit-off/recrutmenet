<?php

namespace App\Livewire\Applications;

use App\Exceptions\WorkflowException;
use App\Models\Application;
use App\Services\ApplicationWorkflow;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Détail d'une candidature côté candidat : statut, créneaux, frise. Jamais d'avis ni de compte-rendu.
 */
#[Layout('components.layouts.app')]
class Show extends Component
{
    #[Locked]
    public int $applicationId;

    public function mount(Application $application): void
    {
        $this->authorize('viewAsCandidate', $application);
        $this->applicationId = $application->id;
    }

    public function application(): Application
    {
        $application = Application::with(['jobPost.sector', 'interview.slots', 'interview.participants'])->findOrFail($this->applicationId);
        $this->authorize('viewAsCandidate', $application);

        return $application;
    }

    public function withdraw(ApplicationWorkflow $workflow): void
    {
        $application = $this->application();
        $this->authorize('withdraw', $application);

        try {
            $workflow->withdraw($application, auth()->user());
            session()->flash('success', 'Votre candidature a été retirée.');
        } catch (WorkflowException $e) {
            session()->flash('error', $e->getMessage());
        }

        $this->redirectRoute('applications.show', $application);
    }

    public string $refusalReason = '';

    public string $proposedDate = '';

    public string $proposedTime = '';

    public function acceptSlot(ApplicationWorkflow $workflow): void
    {
        $application = $this->application();
        $this->authorize('respondToSlot', $application);

        $this->runWorkflow(
            fn () => $workflow->candidateAcceptSlot($application, auth()->user()),
            fn ($slot) => 'Rendez-vous confirmé le '.$slot->longLabel().'. La direction et le DRH ont été prévenus.',
        );
    }

    public function refuseSlot(ApplicationWorkflow $workflow): void
    {
        $application = $this->application();
        $this->authorize('respondToSlot', $application);

        $this->validate([
            'refusalReason' => 'required|string|min:5|max:2000',
            'proposedDate' => 'required|date_format:Y-m-d|after_or_equal:today',
            'proposedTime' => 'required|date_format:H:i',
        ], [
            'refusalReason.required' => 'Indiquez le motif du refus pour continuer.',
        ], [
            'refusalReason' => 'motif du refus',
            'proposedDate' => 'date proposée',
            'proposedTime' => 'heure',
        ]);

        $startsAt = CarbonImmutable::createFromFormat('Y-m-d H:i', $this->proposedDate.' '.$this->proposedTime, config('app.timezone'));
        if ($startsAt->isPast()) {
            $this->addError('proposedTime', 'Choisissez un horaire dans le futur.');

            return;
        }

        $this->runWorkflow(
            fn () => $workflow->candidateRefuseSlot($application, auth()->user(), $this->refusalReason, $startsAt),
            fn ($slot) => 'Proposition envoyée : '.$slot->longLabel().'. En attente de la réponse de la direction.',
        );
    }

    private function runWorkflow(Closure $callback, Closure $successMessage): void
    {
        try {
            $result = $callback();
        } catch (WorkflowException $e) {
            $this->addError('slot', $e->getMessage());

            return;
        }

        $this->reset('refusalReason', 'proposedDate', 'proposedTime');
        session()->flash('success', $successMessage($result));
        $this->redirectRoute('applications.show', $this->applicationId);
    }

    public function render(): View
    {
        $application = $this->application();

        return view('livewire.applications.show', [
            'application' => $application,
            'timeline' => $application->candidateTimeline(),
        ])->title($application->jobPost->title);
    }
}
