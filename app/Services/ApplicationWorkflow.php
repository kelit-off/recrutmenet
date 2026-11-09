<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\JobPostStatus;
use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Enums\SlotSide;
use App\Enums\SlotStatus;
use App\Exceptions\WorkflowException;
use App\Models\Application;
use App\Models\Interview;
use App\Models\InterviewSlot;
use App\Models\JobPost;
use App\Models\Opinion;
use App\Models\User;
use App\Notifications\ApplicationAccepted;
use App\Notifications\ApplicationRejected;
use App\Notifications\ApplicationSubmitted;
use App\Notifications\CounterProposalRefused;
use App\Notifications\CounterProposed;
use App\Notifications\FirstOpinionGiven;
use App\Notifications\InterviewConfirmed;
use App\Notifications\InterviewProposed;
use App\Notifications\RecruitmentValidated;
use App\Notifications\ReportFinalized;
use Carbon\CarbonInterface;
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

    /**
     * La direction propose le premier créneau d'entretien et désigne les participants.
     *
     * @param  list<int>  $participantIds
     */
    public function proposeInterview(
        Application $application,
        User $director,
        CarbonInterface $startsAt,
        int $durationMinutes,
        ?string $locationOrLink,
        array $participantIds,
    ): InterviewSlot {
        Gate::forUser($director)->authorize('proposeInterview', $application);
        $this->requireFutureSlot($startsAt, $durationMinutes);

        $participants = User::query()->interviewers()->whereKey($participantIds)->pluck('id');
        if ($participants->isEmpty() || $participants->count() !== count(array_unique($participantIds))) {
            throw new WorkflowException("Choisissez au moins un participant habilité à mener l'entretien.");
        }

        $slot = DB::transaction(function () use ($application, $director, $startsAt, $durationMinutes, $locationOrLink, $participants) {
            $interview = Interview::firstOrCreate(['application_id' => $application->id]);
            $interview->update(['location_or_link' => $locationOrLink]);
            $interview->participants()->sync($participants);

            $slot = $this->createSlot($interview, $director, SlotSide::Direction, $startsAt, $durationMinutes);

            $this->transition(
                $application,
                from: ApplicationStatus::Accepted,
                to: ApplicationStatus::InterviewProposed,
                causer: $director,
                event: 'interview_proposed',
                description: 'Entretien proposé le '.$slot->shortLabel().' ('.$durationMinutes.' min)',
                properties: ['slot_id' => $slot->id, 'starts_at' => $slot->starts_at->toIso8601String()],
                candidateText: 'Entretien proposé le '.$slot->shortLabel(),
            );

            return $slot;
        });

        $this->notifier->send(new InterviewProposed($application, $slot));

        return $slot;
    }

    /** Le candidat accepte le créneau proposé par la direction. */
    public function candidateAcceptSlot(Application $application, User $candidate): InterviewSlot
    {
        Gate::forUser($candidate)->authorize('respondToSlot', $application);

        $slot = $this->pendingSlot($application, SlotSide::Direction);

        DB::transaction(function () use ($application, $candidate, $slot) {
            $this->closeSlot($slot, $candidate, SlotStatus::Accepted);

            $this->transition(
                $application,
                from: ApplicationStatus::InterviewProposed,
                to: ApplicationStatus::InterviewConfirmed,
                causer: $candidate,
                event: 'slot_accepted',
                description: 'Créneau du '.$slot->shortLabel().' accepté par le candidat',
                properties: ['slot_id' => $slot->id],
                candidateText: 'Créneau du '.$slot->shortLabel().' accepté — entretien confirmé',
            );
        });

        $this->notifier->send(new InterviewConfirmed($application, $slot));

        return $slot;
    }

    /** Le candidat refuse le créneau (motif obligatoire) et propose un autre horaire. */
    public function candidateRefuseSlot(Application $application, User $candidate, string $reason, CarbonInterface $proposedStartsAt): InterviewSlot
    {
        Gate::forUser($candidate)->authorize('respondToSlot', $application);
        $this->requireText($reason, 'Le motif du refus est obligatoire.');

        $refused = $this->pendingSlot($application, SlotSide::Direction);
        $this->requireFutureSlot($proposedStartsAt, $refused->duration_minutes);

        $counter = DB::transaction(function () use ($application, $candidate, $reason, $proposedStartsAt, $refused) {
            $this->closeSlot($refused, $candidate, SlotStatus::Refused, $reason);
            $counter = $this->createSlot($refused->interview, $candidate, SlotSide::Candidate, $proposedStartsAt, $refused->duration_minutes);

            $this->transition(
                $application,
                from: ApplicationStatus::InterviewProposed,
                to: ApplicationStatus::CounterProposed,
                causer: $candidate,
                event: 'counter_proposed',
                description: 'Créneau du '.$refused->shortLabel().' refusé par le candidat — motif : '.rtrim($reason, '. ').'. Contre-proposition : '.$counter->shortLabel(),
                properties: ['refused_slot_id' => $refused->id, 'slot_id' => $counter->id, 'reason' => $reason],
                candidateText: 'Créneau du '.$refused->shortLabel().' refusé — vous avez proposé le '.$counter->shortLabel(),
            );

            return $counter;
        });

        $this->notifier->send(new CounterProposed($application, $counter, $reason));

        return $counter;
    }

    /** La direction accepte l'horaire proposé par le candidat. */
    public function acceptCounterProposal(Application $application, User $director): InterviewSlot
    {
        Gate::forUser($director)->authorize('respondToCounterProposal', $application);

        $slot = $this->pendingSlot($application, SlotSide::Candidate);
        $this->requireFutureSlot($slot->starts_at, $slot->duration_minutes, 'Ce créneau est déjà passé : refusez-le et proposez-en un autre.');

        DB::transaction(function () use ($application, $director, $slot) {
            $this->closeSlot($slot, $director, SlotStatus::Accepted);

            $this->transition(
                $application,
                from: ApplicationStatus::CounterProposed,
                to: ApplicationStatus::InterviewConfirmed,
                causer: $director,
                event: 'counter_accepted',
                description: 'Horaire du candidat ('.$slot->shortLabel().') accepté par la direction',
                properties: ['slot_id' => $slot->id],
                candidateText: 'Votre horaire du '.$slot->shortLabel().' est accepté — entretien confirmé',
            );
        });

        $this->notifier->send(new InterviewConfirmed($application, $slot));

        return $slot;
    }

    /** La direction refuse l'horaire du candidat (motif obligatoire) et propose un nouveau créneau. */
    public function refuseCounterProposal(
        Application $application,
        User $director,
        string $reason,
        CarbonInterface $newStartsAt,
        ?int $durationMinutes = null,
    ): InterviewSlot {
        Gate::forUser($director)->authorize('respondToCounterProposal', $application);
        $this->requireText($reason, 'Le motif du refus est obligatoire.');

        $refused = $this->pendingSlot($application, SlotSide::Candidate);
        $durationMinutes ??= $refused->duration_minutes;
        $this->requireFutureSlot($newStartsAt, $durationMinutes);

        $slot = DB::transaction(function () use ($application, $director, $reason, $newStartsAt, $durationMinutes, $refused) {
            $this->closeSlot($refused, $director, SlotStatus::Refused, $reason);
            $slot = $this->createSlot($refused->interview, $director, SlotSide::Direction, $newStartsAt, $durationMinutes);

            $this->transition(
                $application,
                from: ApplicationStatus::CounterProposed,
                to: ApplicationStatus::InterviewProposed,
                causer: $director,
                event: 'counter_refused',
                description: 'Horaire du candidat ('.$refused->shortLabel().') refusé — motif : '.rtrim($reason, '. ').'. Nouveau créneau : '.$slot->shortLabel(),
                properties: ['refused_slot_id' => $refused->id, 'slot_id' => $slot->id, 'reason' => $reason],
                candidateText: 'Votre horaire du '.$refused->shortLabel().' est refusé — motif : '.rtrim($reason, '. ').'. Nouveau créneau proposé le '.$slot->shortLabel(),
            );

            return $slot;
        });

        $this->notifier->send(new CounterProposalRefused($application, $slot, $reason));

        return $slot;
    }

    /** Sauvegarde (automatique ou manuelle) du brouillon de compte-rendu : pas de changement de statut, pas d'historique. */
    public function saveReportDraft(Application $application, User $author, ?string $report): Interview
    {
        Gate::forUser($author)->authorize('writeReport', $application);

        $interview = $application->interview;
        $interview->disableLogging();
        $interview->update(['report' => $report]);
        $interview->enableLogging();

        return $interview;
    }

    /** Finalise le compte-rendu : l'entretien passe à « réalisé » et le compte-rendu n'est plus modifiable. */
    public function finalizeReport(Application $application, User $author, ?string $report): Interview
    {
        Gate::forUser($author)->authorize('writeReport', $application);
        $this->requireText(strip_tags((string) $report), 'Le compte-rendu est vide.');

        $interview = DB::transaction(function () use ($application, $author, $report) {
            $interview = $application->interview;
            $interview->forceFill(['report' => $report, 'report_finalized_at' => now()])->save();

            $this->transition(
                $application,
                from: ApplicationStatus::InterviewConfirmed,
                to: ApplicationStatus::InterviewDone,
                causer: $author,
                event: 'report_finalized',
                description: 'Compte-rendu d\'entretien finalisé',
                candidateText: 'Entretien réalisé',
            );

            return $interview;
        });

        $this->notifier->send(new ReportFinalized($application, $interview->confirmedSlot));

        return $interview;
    }

    /** Avis d'un participant à l'issue de l'entretien. */
    public function giveInterviewOpinion(Application $application, User $participant, OpinionValue $value, string $comment): Opinion
    {
        Gate::forUser($participant)->authorize('giveInterviewOpinion', $application);
        $this->requireText($comment, 'Le commentaire est obligatoire.');

        return DB::transaction(function () use ($application, $participant, $value, $comment) {
            $opinion = $this->saveOpinion($application, $participant, OpinionType::Interview, $value, $comment);
            $this->log($application, $participant, 'interview_opinion', 'Avis d\'entretien : '.$value->getLabel().' — '.$comment, [
                'opinion' => $value->value,
            ]);

            return $opinion;
        });
    }

    /** Avis du DRH, préalable obligatoire à la validation. */
    public function giveHrOpinion(Application $application, User $hr, OpinionValue $value, string $comment): Opinion
    {
        Gate::forUser($hr)->authorize('giveHrOpinion', $application);
        $this->requireText($comment, 'Le commentaire est obligatoire.');

        return DB::transaction(function () use ($application, $hr, $value, $comment) {
            $opinion = $this->saveOpinion($application, $hr, OpinionType::Hr, $value, $comment);
            $this->log($application, $hr, 'hr_opinion', 'Avis DRH : '.$value->getLabel().' — '.$comment, [
                'opinion' => $value->value,
            ]);

            return $opinion;
        });
    }

    /**
     * Décision finale du DRH. Un recrutement consomme une place de l'offre, qui se ferme à 0.
     */
    public function validateRecruitment(Application $application, User $hr, bool $hired): Application
    {
        Gate::forUser($hr)->authorize('validate', $application);

        DB::transaction(function () use ($application, $hr, $hired) {
            $this->transition(
                $application,
                from: ApplicationStatus::InterviewDone,
                to: $hired ? ApplicationStatus::Hired : ApplicationStatus::NotRetained,
                causer: $hr,
                event: $hired ? 'hired' : 'not_retained',
                description: $hired ? 'Recrutement validé par le DRH' : 'Candidat non retenu (décision DRH)',
                attributes: ['validated_by' => $hr->id, 'validated_at' => now()],
                candidateText: $hired ? 'Recrutement validé' : 'Candidature non retenue',
            );

            if ($hired) {
                $this->consumePosition($application, $hr);
            }
        });

        $this->notifier->send(new RecruitmentValidated($application));

        return $application;
    }

    protected function consumePosition(Application $application, User $hr): void
    {
        /** @var JobPost $jobPost */
        $jobPost = JobPost::withTrashed()->lockForUpdate()->findOrFail($application->job_post_id);
        $jobPost->positions_count = max(0, $jobPost->positions_count - 1);

        if ($jobPost->positions_count === 0) {
            $jobPost->status = JobPostStatus::Closed;
        }

        $jobPost->save();

        if ($jobPost->status === JobPostStatus::Closed) {
            activity('job_post')
                ->performedOn($jobPost)
                ->causedBy($hr)
                ->event('closed')
                ->log('Offre « '.$jobPost->title.' » fermée automatiquement : toutes les places sont pourvues');
        }
    }

    protected function pendingSlot(Application $application, SlotSide $side): InterviewSlot
    {
        $slot = InterviewSlot::query()
            ->where('status', SlotStatus::Pending)
            ->whereHas('interview', fn ($q) => $q->where('application_id', $application->id))
            ->first();

        if (! $slot || $slot->proposed_by_side !== $side) {
            throw new WorkflowException('Aucun créneau en attente de réponse.');
        }

        return $slot;
    }

    protected function createSlot(Interview $interview, User $author, SlotSide $side, CarbonInterface $startsAt, int $durationMinutes): InterviewSlot
    {
        if ($interview->pendingSlot()->exists()) {
            throw new WorkflowException('Un créneau est déjà en attente de réponse pour cet entretien.');
        }

        return $interview->slots()->create([
            'proposed_by' => $author->id,
            'proposed_by_side' => $side,
            'starts_at' => $startsAt,
            'duration_minutes' => $durationMinutes,
        ]);
    }

    protected function closeSlot(InterviewSlot $slot, User $responder, SlotStatus $status, ?string $reason = null): void
    {
        $slot->forceFill([
            'status' => $status,
            'refusal_reason' => $reason,
            'responded_by' => $responder->id,
            'responded_at' => now(),
        ])->save();

        if ($status === SlotStatus::Accepted) {
            $slot->interview->forceFill(['confirmed_slot_id' => $slot->id])->save();
        }
    }

    protected function requireFutureSlot(CarbonInterface $startsAt, int $durationMinutes, string $message = 'Le créneau doit être dans le futur.'): void
    {
        if ($startsAt->isPast()) {
            throw new WorkflowException($message);
        }

        if ($durationMinutes < 10 || $durationMinutes > 480) {
            throw new WorkflowException("La durée de l'entretien doit être comprise entre 10 minutes et 8 heures.");
        }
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
