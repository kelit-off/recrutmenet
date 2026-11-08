<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Gestion des rôles et des droits (ressource Filament Shield) : réservée à `roles.manage`.
 */
class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::RolesManage->value);
    }

    public function view(User $user, Role $role): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Role $role): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Role $role): bool
    {
        // Les rôles métier sont référencés dans le code (App\Enums\Role) : on ne peut pas les supprimer.
        return $this->viewAny($user) && \App\Enums\Role::tryFrom($role->name) === null;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
