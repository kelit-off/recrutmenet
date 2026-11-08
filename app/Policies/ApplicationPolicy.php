<?php

namespace App\Policies;

use App\Enums\ApplicationStatus;
use App\Enums\OpinionType;
use App\Enums\Permission;
use App\Models\Application;
use App\Models\User;

/**
 * Chaque capacité combine la permission métier, la visibilité de la candidature et son statut :
 * elle répond à « cet utilisateur peut-il faire cette action maintenant ? ».
 */
class ApplicationPolicy
{
    /** Liste des candidatures dans le back-office. */
    public function viewAny(User $user): bool
    {
        return $user->canAny([Permission::ApplicationsViewAll->value, Permission::ApplicationsViewSector->value]);
    }

    /** Fiche candidature dans le back-office (dossier, avis, compte-rendu). */
    public function view(User $user, Application $application): bool
    {
        if ($user->can(Permission::ApplicationsViewAll->value)) {
            return true;
        }

        return $user->can(Permission::ApplicationsViewSector->value)
            && in_array($application->jobPost->sector_id, $user->supervisedSectorIds(), true);
    }

    /** Vue candidat (espace membre) : statuts et créneaux uniquement. */
    public function viewAsCandidate(User $user, Application $application): bool
    {
        return $application->user_id === $user->id;
    }

    public function withdraw(User $user, Application $application): bool
    {
        return $this->viewAsCandidate($user, $application) && $application->status->canBeWithdrawn();
    }

    public function giveFirstOpinion(User $user, Application $application): bool
    {
        return $user->can(Permission::OpinionsFirst->value)
            && $this->view($user, $application)
            && $this->statusIn($application, ApplicationStatus::Pending, ApplicationStatus::FirstOpinionGiven);
    }

    /** Accepter ou refuser la candidature (tri). */
    public function decide(User $user, Application $application): bool
    {
        return $user->can(Permission::ApplicationsDecide->value)
            && $this->statusIn($application, ApplicationStatus::Pending, ApplicationStatus::FirstOpinionGiven);
    }

    /** Premier créneau, une fois la candidature acceptée. */
    public function proposeInterview(User $user, Application $application): bool
    {
        return $user->can(Permission::InterviewsManage->value)
            && $this->statusIn($application, ApplicationStatus::Accepted);
    }

    /** Accepter ou refuser l'horaire proposé par le candidat. */
    public function respondToCounterProposal(User $user, Application $application): bool
    {
        return $user->can(Permission::InterviewsManage->value)
            && $this->statusIn($application, ApplicationStatus::CounterProposed);
    }

    /** Le candidat accepte ou refuse le créneau proposé par la direction. */
    public function respondToSlot(User $user, Application $application): bool
    {
        return $this->viewAsCandidate($user, $application)
            && $this->statusIn($application, ApplicationStatus::InterviewProposed);
    }

    /** Rédiger et finaliser le compte-rendu : participants de l'entretien uniquement. */
    public function writeReport(User $user, Application $application): bool
    {
        return $user->can(Permission::InterviewsReport->value)
            && $this->statusIn($application, ApplicationStatus::InterviewConfirmed)
            && $application->interview !== null
            && ! $application->interview->isReportFinalized()
            && $application->interview->isParticipant($user);
    }

    public function giveInterviewOpinion(User $user, Application $application): bool
    {
        return $user->can(Permission::OpinionsInterview->value)
            && $this->statusIn($application, ApplicationStatus::InterviewConfirmed, ApplicationStatus::InterviewDone)
            && $application->interview?->isParticipant($user) === true;
    }

    public function giveHrOpinion(User $user, Application $application): bool
    {
        return $user->can(Permission::RecruitmentValidate->value)
            && $this->statusIn($application, ApplicationStatus::InterviewDone);
    }

    /** Décision finale (recruté / non retenu) : DRH, après avoir donné son propre avis. */
    public function validate(User $user, Application $application): bool
    {
        return $this->giveHrOpinion($user, $application)
            && $application->opinions()->where('user_id', $user->id)->where('type', OpinionType::Hr)->exists();
    }

    /** Les candidatures sont créées depuis l'espace membre, jamais depuis le back-office. */
    public function create(User $user): bool
    {
        return false;
    }

    /** Aucune modification directe : tout passe par les actions du workflow. */
    public function update(User $user, Application $application): bool
    {
        return false;
    }

    public function delete(User $user, Application $application): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function statusIn(Application $application, ApplicationStatus ...$statuses): bool
    {
        return in_array($application->status, $statuses, true);
    }
}
