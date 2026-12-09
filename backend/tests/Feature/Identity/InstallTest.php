<?php

use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;

it('crée le premier administrateur invité, sans mot de passe, et affiche son lien d’invitation', function () {
    $this->artisan('docflow:install', ['--admin-email' => 'Admin@DCS.example', '--admin-name' => 'Awa Ndiaye'])
        ->expectsOutputToContain('Administrateur « admin » créé')
        ->expectsOutputToContain('/invitation?email=admin%40dcs.example&token=')
        ->assertSuccessful();

    $admin = User::query()->where('username', 'admin')->sole();
    expect($admin->status)->toBe(User::STATUS_INVITED)
        ->and($admin->password)->toBeNull()
        ->and($admin->getRoleNames()->all())->toBe(['admin_fonctionnel']);

    // Relancée à chaque démarrage tant que le compte n'est pas activé : nouveau lien, aucun autre compte
    $this->artisan('docflow:install', ['--admin-email' => 'autre@dcs.example'])
        ->expectsOutputToContain('pas encore activé')
        ->expectsOutputToContain('/invitation?email=admin%40dcs.example&token=')
        ->assertSuccessful();
    expect(User::query()->count())->toBe(1);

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
