<?php

namespace Database\Seeders;

use App\Modules\Identity\Support\AccessCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions et rôles de la V1, depuis AccessCatalog (idempotent : peut être rejoué).
 * Avec docflow.security.all_permissions, chaque rôle reçoit toutes les permissions du catalogue.
 */
class AccessSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (AccessCatalog::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (AccessCatalog::ROLES as $name => $def) {
            $role = Role::findOrCreate($name, 'web');
            $role->forceFill(['label' => $def['label'], 'mfa_required' => $def['mfa_required']])->save();
            $role->syncPermissions(config('docflow.security.all_permissions') ? AccessCatalog::PERMISSIONS : $def['permissions']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
