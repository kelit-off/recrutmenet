<?php

namespace App\Livewire\Applications;

use App\Exceptions\WorkflowException;
use App\Models\Application;
use App\Services\ApplicationWorkflow;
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

    public function render(): View
    {
        $application = $this->application();

        return view('livewire.applications.show', [
            'application' => $application,
            'timeline' => $application->candidateTimeline(),
        ])->title($application->jobPost->title);
    }
}
