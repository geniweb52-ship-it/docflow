<?php

namespace App\Modules\Identity\Console;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\Invitations;
use App\Modules\Organization\Models\Service;
use Database\Seeders\AccessSeeder;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Installation et mise à jour d'un serveur (lancée à chaque démarrage, sans effet si tout est en place) :
 * - données de référence (niveaux de confidentialité, services) seulement si la base est vide, pour ne jamais
 *   écraser ce que l'administration a modifié ;
 * - rôles et permissions resynchronisés sur le catalogue du code ;
 * - premier administrateur s'il n'en existe aucun : compte « invité » sans mot de passe, dont le lien d'invitation est
 *   affiché. C'est un administrateur complet (administration + responsable archives, toutes les permissions) avec un
 *   périmètre sur chaque service au niveau de confidentialité le plus élevé. Aucun compte de démonstration hors développement.
 */
class InstallDocFlow extends Command
{
    protected $signature = 'docflow:install
        {--admin-email= : Courriel du premier administrateur (utilisé seulement s’il n’en existe aucun)}
        {--admin-name=Administrateur DocFlow : Nom affiché}
        {--admin-username=admin : Identifiant de connexion}
        {--service=DIR : Code du service de rattachement}';

    protected $description = 'Prépare la base (références, rôles) et crée le premier administrateur';

    /** Rôles du premier administrateur : à eux deux, toutes les permissions du catalogue. */
    private const ADMIN_ROLES = ['admin_fonctionnel', 'responsable_archives'];

    public function handle(Invitations $invitations, AuditLogger $audit): int
    {
        if (! Service::query()->exists()) {
            $this->call('db:seed', ['--class' => ReferenceSeeder::class, '--force' => true]);
        }
        $this->call('db:seed', ['--class' => AccessSeeder::class, '--force' => true]);

        // Comptes désignés par la configuration : accès complet réappliqué à chaque démarrage (rôles et périmètres)
        foreach (User::query()->whereIn('username', config('docflow.full_access_usernames'))->get() as $user) {
            $this->grantFullAccess($user);
            $this->info("Accès complet appliqué à « {$user->username} ».");
        }

        if (User::role('admin_fonctionnel')->where('status', User::STATUS_ACTIVE)->exists()) {
            $this->info('Un administrateur existe déjà.');

            return self::SUCCESS;
        }
        // Administrateur créé mais lien d'invitation perdu ou expiré : un nouveau lien à chaque démarrage, l'ancien cesse de fonctionner
        $invited = User::role('admin_fonctionnel')->where('status', User::STATUS_INVITED)->orderBy('created_at')->first();
        if ($invited !== null) {
            $this->grantFullAccess($invited);
            $this->info("Administrateur « {$invited->username} » pas encore activé. Nouveau lien d’invitation, valable ".config('docflow.invitation_ttl_hours').' heures :');
            $this->line($invitations->link($invited));

            return self::SUCCESS;
        }
        if (! $this->option('admin-email')) {
            $this->warn('Aucun administrateur : relancez avec --admin-email pour le créer.');

            return self::SUCCESS;
        }

        $data = [
            'email' => mb_strtolower(trim((string) $this->option('admin-email'))),
            'name' => trim((string) $this->option('admin-name')),
            'username' => mb_strtolower(trim((string) $this->option('admin-username'))),
            'service' => (string) $this->option('service'),
        ];
        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9._-]+$/', 'unique:users,username'],
            'service' => ['required', 'exists:services,code'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($data, $audit) {
            $serviceId = Service::query()->where('code', $data['service'])->value('id');
            $user = new User([
                'name' => $data['name'], 'username' => $data['username'], 'email' => $data['email'],
                'service_id' => $serviceId, 'title' => 'Administrateur', 'status' => User::STATUS_INVITED,
            ]);
            $user->save();
            $this->grantFullAccess($user);
            $audit->record('user.create', $user, context: ['roles' => implode(', ', self::ADMIN_ROLES), 'origine' => 'installation'], system: true);

            return $user;
        });

        $this->info("Administrateur « {$user->username} » créé. Lien d’invitation, valable ".config('docflow.invitation_ttl_hours').' heures :');
        $this->line($invitations->link($user));

        return self::SUCCESS;
    }

    /**
     * Tous les rôles d'administration et un périmètre sur chaque service, au niveau de confidentialité le plus élevé.
     */
    private function grantFullAccess(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->syncRoles(self::ADMIN_ROLES);
            $levelId = ConfidentialityLevel::query()->orderByDesc('rank')->value('id');
            foreach (Service::query()->pluck('id') as $serviceId) {
                $user->scopes()->updateOrCreate(['service_id' => $serviceId], ['confidentiality_level_id' => $levelId]);
            }
        });
    }
}
