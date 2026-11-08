<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Enums\Role;
use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;

/**
 * @property User $record
 */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['role_names'] = $this->record->getRoleNames()->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $old = $this->record->getRoleNames()->sort()->values()->all();

        // Un rôle non attribuable par l'utilisateur courant (ex. Admin) est conservé tel quel.
        $assignable = array_keys(UserResource::assignableRoles());
        $kept = array_diff($old, $assignable);
        $new = collect($data['role_names'] ?? [])->intersect($assignable)->merge($kept)->unique()->sort()->values()->all();

        if ($new !== $old) {
            $this->record->syncRoles($new);

            activity('user')
                ->performedOn($this->record)
                ->causedBy(auth()->user())
                ->event('roles_changed')
                ->withProperties(['old_roles' => $old, 'roles' => $new])
                ->log('Rôles modifiés : '.(implode(', ', $old) ?: 'aucun').' → '.(implode(', ', $new) ?: 'aucun'));
        }

        unset($data['role_names'], $data['name'], $data['email'], $data['discord_username']);

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return UserResource::getUrl();
    }

    /** Évite de retirer son propre accès DRH par erreur. */
    protected function beforeValidate(): void
    {
        if ($this->record->is(auth()->user()) && ! in_array(Role::Hr->value, $this->data['role_names'] ?? [], true) && $this->record->hasRole(Role::Hr->value)) {
            $this->data['role_names'][] = Role::Hr->value;
        }
    }
}
