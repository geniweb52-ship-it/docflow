<?php

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Location;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use Database\Seeders\AccessSeeder;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed([ReferenceSeeder::class, AccessSeeder::class]);
        // Requêtes « du frontend » : Sanctum active alors la session par cookie
        $this->withHeaders(['Referer' => 'http://localhost/', 'Accept' => 'application/json']);
    })
    ->in('Feature');

const TEST_PASSWORD = 'DocFlow-2026!';
const TEST_MFA_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

/**
 * Compte de test avec rôles et périmètre.
 *
 * @param  list<string>  $roles
 * @param  array<string, mixed>  $attributes
 */
function makeUser(array $roles = ['agent'], string $service = 'ACH', string $level = 'interne', bool $mfa = false, array $attributes = []): User
{
    $factory = User::factory();
    if ($mfa) {
        $factory = $factory->withMfa(TEST_MFA_SECRET);
    }
    $user = $factory->create(['service_id' => Service::query()->where('code', $service)->value('id'), ...$attributes]);
    $user->syncRoles($roles);
    $user->scopes()->create([
        'service_id' => $user->service_id,
        'confidentiality_level_id' => ConfidentialityLevel::query()->where('code', $level)->value('id'),
    ]);

    return $user->fresh();
}

/** Session authentifiée, ouverte « maintenant » (contrôle des 10 heures). */
function signIn(User $user): TestCase
{
    // Le garde sanctum garde en mémoire l'utilisateur de la requête précédente du même test
    Auth::forgetGuards();

    return test()->actingAs($user, 'web')->withSession([AuthController::STARTED_AT_KEY => now()->getTimestamp()]);
}

/** Code TOTP courant pour le secret de test. */
function totp(string $secret = TEST_MFA_SECRET): string
{
    return app(Google2FA::class)->getCurrentOtp($secret);
}

/** Boîte de test sur une tablette, dans un service et un niveau donnés. */
function makeBox(string $service = 'ACH', string $level = 'interne', string $shelf = 'A-R03-T2', array $attributes = []): Box
{
    static $n = 0;
    $n++;
    $location = Location::query()->where('code', $shelf)->firstOrFail();

    return Box::query()->create([
        'reference' => Box::referenceFor($location, 9000 + $n),
        'title' => "Boîte de test {$n}",
        'service_id' => Service::query()->where('code', $service)->value('id'),
        'confidentiality_level_id' => ConfidentialityLevel::query()->where('code', $level)->value('id'),
        'location_id' => $location->id,
        'position' => $n,
        'typology' => 'Contrats',
        'date_from' => '2019-01-01',
        'date_to' => '2019-12-31',
        ...$attributes,
    ]);
}
