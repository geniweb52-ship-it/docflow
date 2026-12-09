<?php

use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\AccessCatalog;
use App\Modules\Organization\Models\Service;
use Spatie\Permission\Models\Role;

it('crée le premier administrateur invité, sans mot de passe, et affiche son lien d’invitation', function () {
    $this->artisan('docflow:install', ['--admin-email' => 'Admin@DCS.example', '--admin-name' => 'Awa Ndiaye'])
        ->expectsOutputToContain('Administrateur « admin » créé')
        ->expectsOutputToContain('/invitation?email=admin%40dcs.example&token=')
        ->assertSuccessful();

    $admin = User::query()->where('username', 'admin')->sole();
    expect($admin->status)->toBe(User::STATUS_INVITED)
        ->and($admin->password)->toBeNull()
        ->and($admin->getRoleNames()->sort()->values()->all())->toBe(['admin_fonctionnel', 'responsable_archives'])
        ->and($admin->getAllPermissions()->pluck('name')->sort()->values()->all())->toBe(collect(AccessCatalog::PERMISSIONS)->sort()->values()->all());
    $topLevel = ConfidentialityLevel::query()->orderByDesc('rank')->value('id');
    expect($admin->scopes()->pluck('confidentiality_level_id')->unique()->all())->toBe([$topLevel])
        ->and($admin->scopes()->count())->toBe(Service::query()->count());

    // Relancée à chaque démarrage tant que le compte n'est pas activé : nouveau lien, droits complétés, aucun autre compte
    $admin->syncRoles(['admin_fonctionnel']);
    $admin->scopes()->delete();
    $this->artisan('docflow:install', ['--admin-email' => 'autre@dcs.example'])
        ->expectsOutputToContain('pas encore activé')
        ->expectsOutputToContain('/invitation?email=admin%40dcs.example&token=')
        ->assertSuccessful();
    expect(User::query()->count())->toBe(1)
        ->and($admin->fresh()->hasRole('responsable_archives'))->toBeTrue()
        ->and($admin->scopes()->count())->toBe(Service::query()->count());

    // Une fois le compte activé : plus de lien
    $admin->forceFill(['status' => User::STATUS_ACTIVE])->save();
    $this->artisan('docflow:install')->expectsOutputToContain('existe déjà')->doesntExpectOutputToContain('/invitation')->assertSuccessful();
});

it('ne réécrit pas les services modifiés par l’administration', function () {
    Service::query()->where('code', 'ACH')->update(['name' => 'Achats et logistique']);

    $this->artisan('docflow:install')->expectsOutputToContain('relancez avec --admin-email')->assertSuccessful();

    expect(Service::query()->where('code', 'ACH')->value('name'))->toBe('Achats et logistique')
        ->and(User::query()->exists())->toBeFalse();
});

it('refuse un courriel invalide', function () {
    $this->artisan('docflow:install', ['--admin-email' => 'pas-un-courriel'])->assertFailed();
    expect(User::query()->exists())->toBeFalse();
});

it('donne toutes les permissions à chaque rôle quand le mode démonstration est activé', function () {
    config(['docflow.security.all_permissions' => true]);

    $this->artisan('docflow:install')->assertSuccessful();

    foreach (array_keys(AccessCatalog::ROLES) as $name) {
        expect(Role::findByName($name)->permissions->pluck('name')->sort()->values()->all())
            ->toBe(collect(AccessCatalog::PERMISSIONS)->sort()->values()->all());
    }
});

it('réapplique l’accès complet aux comptes désignés, même déjà activés', function () {
    $this->artisan('docflow:install', ['--admin-email' => 'admin@dcs.example'])->assertSuccessful();
    $admin = User::query()->where('username', 'admin')->sole();
    $admin->forceFill(['status' => User::STATUS_ACTIVE])->save();
    $admin->syncRoles(['admin_fonctionnel']);
    $admin->scopes()->delete();

    config(['docflow.full_access_usernames' => ['admin']]);
    $this->artisan('docflow:install')->expectsOutputToContain('Accès complet appliqué à « admin »')->assertSuccessful();

    expect($admin->fresh()->hasRole('responsable_archives'))->toBeTrue()
        ->and($admin->scopes()->count())->toBe(Service::query()->count());
});
