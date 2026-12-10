<?php

use App\Modules\Archives\Models\Box;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Models\User;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed(ReferenceSeeder::class);
    app()['env'] = 'production';
});

afterEach(fn () => app()['env'] = 'testing');

it('refuse de charger le jeu de démonstration en production sans DOCFLOW_DEMO_DATA', function () {
    config(['docflow.demo_data' => false]);

    $this->artisan('docflow:demo-data')->assertFailed();
    expect(Box::query()->exists())->toBeFalse();
});

it('charge le jeu une seule fois, sans toucher à l’administrateur ni ouvrir d’accès aux personnes fictives', function () {
    config(['docflow.demo_data' => true]);
    $admin = makeUser(['admin_fonctionnel', 'responsable_archives'], 'DIR', 'secret', attributes: ['username' => 'admin']);
    $admin->forceFill(['password' => 'Mot-de-passe-reel-2026'])->save();

    $this->artisan('docflow:demo-data')->assertSuccessful();

    expect(Box::query()->count())->toBeGreaterThan(0)
        ->and(Hash::check('Mot-de-passe-reel-2026', (string) $admin->fresh()?->password))->toBeTrue()
        ->and(User::query()->where('username', 'a.ndiaye')->value('status'))->toBe(User::STATUS_SUSPENDED)
        ->and(User::query()->where('username', 'a.ndiaye')->value('mfa_secret'))->toBeNull()
        ->and(Hash::check('DocFlow-2026!', (string) User::query()->where('username', 'f.sarr')->value('password')))->toBeFalse()
        ->and(AuditEvent::query()->where('action', 'demo.seed')->exists())->toBeTrue();

    $boxes = Box::query()->count();
    $this->artisan('docflow:demo-data')->assertSuccessful();
    expect(Box::query()->count())->toBe($boxes);
});
