<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Sector;
use App\Models\User;

class SectorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::SectorsManage->value);
    }

    public function view(User $user, Sector $sector): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Sector $sector): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Sector $sector): bool
    {
        // Un secteur qui porte des offres (même supprimées) ne peut pas être supprimé.
        return $this->viewAny($user) && ! $sector->jobPosts()->withTrashed()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
