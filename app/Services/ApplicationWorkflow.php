<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Exceptions\WorkflowException;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Seul point de modification du statut d'une candidature.
 * Chaque méthode publique est une transition : elle vérifie l'état de départ, applique le changement
 * et journalise l'événement en français lisible.
 */
class ApplicationWorkflow
{
    /**
     * @param  array{motivation: string, experience: string, availability: string}  $data
     */
    public function submit(User $candidate, JobPost $jobPost, array $data): Application
    {
        return DB::transaction(function () use ($candidate, $jobPost, $data) {
            $jobPost = JobPost::query()->lockForUpdate()->findOrFail($jobPost->id);

            if (! $jobPost->isOpenForApplications()) {
                throw new WorkflowException("Cette offre n'accepte plus de candidatures.");
            }

            $alreadyActive = Application::query()
                ->active()
                ->where('user_id', $candidate->id)
                ->where('job_post_id', $jobPost->id)
                ->exists();

            if ($alreadyActive) {
                throw new WorkflowException('Vous avez déjà une candidature en cours pour cette offre.');
            }

            $application = new Application([
                ...$data,
                'job_post_id' => $jobPost->id,
                'user_id' => $candidate->id,
            ]);
            $application->disableLogging();
            $application->save();
            $application->enableLogging();

            $this->log($application, $candidate, 'submitted', 'Candidature envoyée pour « '.$jobPost->title.' »', [
                'new_status' => ApplicationStatus::Pending->value,
            ], candidateText: 'Candidature envoyée');

            return $application;
        });
    }

    public function withdraw(Application $application, User $candidate): Application
    {
        if ($application->user_id !== $candidate->id) {
            throw new WorkflowException('Seul le candidat peut retirer sa candidature.');
        }

        if (! $application->status->canBeWithdrawn()) {
            throw new WorkflowException('Cette candidature ne peut plus être retirée.');
        }

        return $this->transition(
            $application,
            from: array_filter(ApplicationStatus::cases(), fn (ApplicationStatus $s) => $s->canBeWithdrawn()),
            to: ApplicationStatus::Withdrawn,
            causer: $candidate,
            event: 'withdrawn',
            description: 'Candidature retirée par le candidat',
            candidateText: 'Candidature retirée',
        );
    }

    /**
     * @param  list<ApplicationStatus>|ApplicationStatus  $from
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $properties
     */
    protected function transition(
        Application $application,
        array|ApplicationStatus $from,
        ApplicationStatus $to,
        User $causer,
        string $event,
        string $description,
        array $attributes = [],
        array $properties = [],
        ?string $candidateText = null,
    ): Application {
        $from = is_array($from) ? array_values($from) : [$from];

        return DB::transaction(function () use ($application, $from, $to, $causer, $event, $description, $attributes, $properties, $candidateText) {
            /** @var Application $locked */
            $locked = Application::query()->lockForUpdate()->findOrFail($application->id);

            if (! in_array($locked->status, $from, true)) {
                throw new WorkflowException(sprintf(
                    'Action impossible : la candidature est « %s ».',
                    $locked->status->getLabel(),
                ));
            }

            $old = $locked->status;

            // La transition est journalisée explicitement ci-dessous : pas de doublon par LogsActivity.
            $application->disableLogging();
            $application->forceFill(['status' => $to, ...$attributes])->save();
            $application->enableLogging();

            $this->log($application, $causer, $event, $description, [
                'old_status' => $old->value,
                'new_status' => $to->value,
                ...$properties,
            ], $candidateText);

            return $application;
        });
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  string|null  $candidateText  Texte affiché dans la frise du candidat ; null = entrée interne (avis, compte-rendu…).
     */
    protected function log(Application $application, User $causer, string $event, string $description, array $properties = [], ?string $candidateText = null): void
    {
        activity('workflow')
            ->performedOn($application)
            ->causedBy($causer)
            ->event($event)
            ->withProperties([...$properties, 'candidate' => $candidateText])
            ->log($description);
    }
}
