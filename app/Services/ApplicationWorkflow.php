<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Exceptions\WorkflowException;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\Opinion;
use App\Models\User;
use App\Notifications\ApplicationAccepted;
use App\Notifications\ApplicationRejected;
use App\Notifications\ApplicationSubmitted;
use App\Notifications\FirstOpinionGiven;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Seul point de modification du statut d'une candidature.
 * Chaque méthode publique est une transition : elle vérifie l'état de départ, applique le changement
 * et journalise l'événement en français lisible.
 */
class ApplicationWorkflow
{
    public function __construct(private readonly DiscordNotifier $notifier) {}

    /**
     * @param  array{motivation: string, experience: string, availability: string}  $data
     */
    public function submit(User $candidate, JobPost $jobPost, array $data): Application
    {
        $application = DB::transaction(function () use ($candidate, $jobPost, $data) {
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

        $this->notifier->send(new ApplicationSubmitted($application));

        return $application;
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

    /** Premier avis du responsable de secteur sur le dossier. */
    public function giveFirstOpinion(Application $application, User $manager, OpinionValue $value, string $comment): Opinion
    {
        Gate::forUser($manager)->authorize('giveFirstOpinion', $application);
        $this->requireText($comment, 'Le commentaire est obligatoire.');

        $opinion = DB::transaction(function () use ($application, $manager, $value, $comment) {
            $opinion = $this->saveOpinion($application, $manager, OpinionType::First, $value, $comment);

            $this->transition(
                $application,
                from: [ApplicationStatus::Pending, ApplicationStatus::FirstOpinionGiven],
                to: ApplicationStatus::FirstOpinionGiven,
                causer: $manager,
                event: 'first_opinion',
                description: 'Premier avis : '.$value->getLabel().' — '.$comment,
                properties: ['opinion' => $value->value],
            );

            return $opinion;
        });

        $this->notifier->send(new FirstOpinionGiven($application));

        return $opinion;
    }

    /** Tri : la direction retient la candidature pour un entretien. */
    public function accept(Application $application, User $director): Application
    {
        Gate::forUser($director)->authorize('decide', $application);

        $this->transition(
            $application,
            from: [ApplicationStatus::Pending, ApplicationStatus::FirstOpinionGiven],
            to: ApplicationStatus::Accepted,
            causer: $director,
            event: 'accepted',
            description: 'Candidature acceptée pour un entretien',
            attributes: ['decided_by' => $director->id, 'decided_at' => now(), 'rejection_reason' => null],
            candidateText: 'Candidature acceptée pour un entretien',
        );

        $this->notifier->send(new ApplicationAccepted($application));

        return $application;
    }

    /** Tri : la direction refuse la candidature, motif obligatoire. */
    public function reject(Application $application, User $director, string $reason): Application
    {
        Gate::forUser($director)->authorize('decide', $application);
        $this->requireText($reason, 'Le motif du refus est obligatoire.');

        $this->transition(
            $application,
            from: [ApplicationStatus::Pending, ApplicationStatus::FirstOpinionGiven],
            to: ApplicationStatus::Rejected,
            causer: $director,
            event: 'rejected',
            description: 'Candidature refusée — motif : '.$reason,
            attributes: ['decided_by' => $director->id, 'decided_at' => now(), 'rejection_reason' => $reason],
            properties: ['reason' => $reason],
            candidateText: 'Candidature refusée — motif : '.$reason,
        );

        $this->notifier->send(new ApplicationRejected($application, reason: $reason));

        return $application;
    }

    protected function saveOpinion(Application $application, User $author, OpinionType $type, OpinionValue $value, string $comment): Opinion
    {
        return Opinion::updateOrCreate(
            ['application_id' => $application->id, 'user_id' => $author->id, 'type' => $type],
            ['value' => $value, 'comment' => trim($comment)],
        );
    }

    protected function requireText(?string $text, string $message): void
    {
        if (blank($text)) {
            throw new WorkflowException($message);
        }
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
