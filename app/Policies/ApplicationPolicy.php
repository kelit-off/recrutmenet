<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Application;
use App\Models\User;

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
}
