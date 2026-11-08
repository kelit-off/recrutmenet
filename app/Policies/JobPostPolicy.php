<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\JobPost;
use App\Models\User;

class JobPostPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::JobsManage->value);
    }

    public function view(User $user, JobPost $jobPost): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, JobPost $jobPost): bool
    {
        return $this->viewAny($user);
    }

    public function replicate(User $user, JobPost $jobPost): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, JobPost $jobPost): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function restore(User $user, JobPost $jobPost): bool
    {
        return $this->viewAny($user);
    }

    public function restoreAny(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function forceDelete(User $user, JobPost $jobPost): bool
    {
        // Suppression définitive seulement si aucune candidature n'y est rattachée.
        return $this->viewAny($user) && ! $jobPost->applications()->exists();
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    /** Postuler depuis l'espace membre. */
    public function apply(User $user, JobPost $jobPost): bool
    {
        return $jobPost->isOpenForApplications();
    }
}
