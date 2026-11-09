<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Crée les permissions et rôles manquants. Idempotent : relancé à chaque déploiement.
 *
 * La matrice par défaut (Permission::matrix()) n'est appliquée qu'aux rôles créés par ce passage,
 * pour ne pas écraser les ajustements faits ensuite par un Admin dans Filament Shield.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }

        $matrix = Permission::matrix();

        foreach (Role::cases() as $role) {
            $model = RoleModel::findOrCreate($role->value, 'web');

            if ($model->wasRecentlyCreated) {
                $model->syncPermissions(array_map(fn (Permission $p) => $p->value, $matrix[$role->value] ?? []));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
