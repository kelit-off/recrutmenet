<?php

namespace App\Livewire\Jobs;

use App\Exceptions\WorkflowException;
use App\Models\Application;
use App\Models\JobPost;
use App\Services\ApplicationWorkflow;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('components.layouts.app')]
class Show extends Component
{
    public JobPost $jobPost;

    #[Validate('required|string|min:30|max:5000', as: 'motivation')]
    public string $motivation = '';

    #[Validate('required|string|min:10|max:5000', as: 'expérience')]
    public string $experience = '';

    #[Validate('required|string|max:1000', as: 'disponibilités')]
    public string $availability = '';

    public function mount(JobPost $jobPost): void
    {
        // Les brouillons et offres supprimées ne sont pas publics ; une offre fermée reste consultable.
        abort_if($jobPost->status->value === 'draft', 404);

        $this->jobPost = $jobPost;
    }

    public function apply(ApplicationWorkflow $workflow)
    {
        $user = auth()->user();
        abort_unless($user, 403);

        $this->validate();

        try {
            $application = $workflow->submit($user, $this->jobPost, [
                'motivation' => $this->motivation,
                'experience' => $this->experience,
                'availability' => $this->availability,
            ]);
        } catch (WorkflowException $e) {
            $this->addError('apply', $e->getMessage());

            return null;
        }

        session()->flash('success', 'Candidature envoyée ! Vous serez notifié ici et sur Discord à chaque étape.');

        return $this->redirectRoute('applications.show', $application);
    }

    public function render(): View
    {
        $user = auth()->user();

        $activeApplication = $user
            ? Application::query()->active()->where('user_id', $user->id)->where('job_post_id', $this->jobPost->id)->first()
            : null;

        return view('livewire.jobs.show', [
            'activeApplication' => $activeApplication,
            'canApply' => $this->jobPost->isOpenForApplications(),
        ])->title($this->jobPost->title);
    }
}
