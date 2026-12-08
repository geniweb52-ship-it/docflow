<?php

namespace Database\Seeders;

use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Comptes de démonstration, identiques à ceux de l'API simulée du frontend.
 * Mot de passe : DocFlow-2026! — code MFA : `php artisan docflow:totp <identifiant>`.
 * Le secret MFA de démonstration est public : ce seeder refuse de tourner hors local/test.
 */
class DemoUserSeeder extends Seeder
{
    public const PASSWORD = 'DocFlow-2026!';

    public const MFA_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Comptes de démonstration interdits hors développement.');
        }

        $all = Service::query()->pluck('code')->all();
        $accounts = [
            // identifiant, nom, service, rôles, intitulé, périmètre (services), niveau max, MFA
            ['a.ndiaye', 'Awa Ndiaye', 'ARC', ['responsable_archives'], 'Responsable archives', $all, 'confidentiel', true],
            ['o.gueye', 'Ousmane Gueye', 'ARC', ['archiviste'], 'Archiviste', $all, 'confidentiel', false],
            ['f.sarr', 'Fatou Sarr', 'ACH', ['agent'], 'Agent · Achats', ['ACH'], 'interne', false],
            ['m.diallo', 'Moussa Diallo', 'DIR', ['direction'], 'Directeur administratif et financier', $all, 'secret', true],
            ['k.ba', 'Khady Ba', 'CPT', ['agent'], 'Agent · Comptabilité', ['CPT'], 'confidentiel', false],
            ['a.ndour', 'Aminata Ndour', 'DIR', ['admin_fonctionnel'], 'Administratrice fonctionnelle', [], 'interne', true],
            ['p.sow', 'Pape Sow', 'DIR', ['auditeur'], 'Auditeur interne', $all, 'confidentiel', true],
            ['admin', 'Administrateur DocFlow', 'DIR', ['admin_fonctionnel', 'responsable_archives'], 'Administrateur', $all, 'secret', true],
        ];

        $hash = Hash::make(self::PASSWORD);
        $services = Service::query()->pluck('id', 'code');
        $levels = ConfidentialityLevel::query()->pluck('id', 'code');

        foreach ($accounts as [$username, $name, $service, $roles, $title, $scopeCodes, $level, $mfa]) {
            $user = User::query()->firstOrNew(['username' => $username]);
            $user->fill(['name' => $name, 'email' => "{$username}@dcs.example", 'title' => $title, 'service_id' => $services[$service], 'status' => User::STATUS_ACTIVE]);
            $user->forceFill([
                'password' => $hash,
                'mfa_secret' => $mfa ? self::MFA_SECRET : null,
                'mfa_confirmed_at' => $mfa ? now() : null,
                'failed_logins' => 0,
                'locked_until' => null,
            ])->save();
            $user->syncRoles($roles);
            $user->scopes()->delete();
            foreach ($scopeCodes as $code) {
                $user->scopes()->create(['service_id' => $services[$code], 'confidentiality_level_id' => $levels[$level]]);
            }
        }
    }
}
