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
 * - premier administrateur fonctionnel s'il n'en existe aucun : compte « invité » sans mot de passe, dont le lien
 *   d'invitation est affiché. Aucun compte de démonstration hors développement.
 */
class InstallDocFlow extends Command
{
    protected $signature = 'docflow:install
        {--admin-email= : Courriel du premier administrateur (utilisé seulement s’il n’en existe aucun)}
        {--admin-name=Administrateur DocFlow : Nom affiché}
        {--admin-username=admin : Identifiant de connexion}
        {--service=DIR : Code du service de rattachement}';

    protected $description = 'Prépare la base (références, rôles) et crée le premier administrateur';

    public function handle(Invitations $invitations, AuditLogger $audit): int
    {
        if (! Service::query()->exists()) {
            $this->call('db:seed', ['--class' => ReferenceSeeder::class, '--force' => true]);
        }
        $this->call('db:seed', ['--class' => AccessSeeder::class, '--force' => true]);

        if (User::role('admin_fonctionnel')->where('status', User::STATUS_ACTIVE)->exists()) {
            $this->info('Un administrateur existe déjà.');

            return self::SUCCESS;
        }
        // Administrateur créé mais lien d'invitation perdu ou expiré : un nouveau lien à chaque démarrage, l'ancien cesse de fonctionner
        $invited = User::role('admin_fonctionnel')->where('status', User::STATUS_INVITED)->orderBy('created_at')->first();
        if ($invited !== null) {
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
                'service_id' => $serviceId, 'title' => 'Administrateur fonctionnel', 'status' => User::STATUS_INVITED,
            ]);
            $user->save();
            $user->syncRoles(['admin_fonctionnel']);
            $user->scopes()->create([
                'service_id' => $serviceId,
                'confidentiality_level_id' => ConfidentialityLevel::query()->where('code', 'interne')->value('id'),
            ]);
            $audit->record('user.create', $user, context: ['roles' => 'admin_fonctionnel', 'origine' => 'installation'], system: true);

            return $user;
        });

        $this->info("Administrateur « {$user->username} » créé. Lien d’invitation, valable ".config('docflow.invitation_ttl_hours').' heures :');
        $this->line($invitations->link($user));

        return self::SUCCESS;
    }
}
