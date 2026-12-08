<?php

namespace App\Modules\Audit\Console;

use App\Modules\Audit\Services\DatabaseGrants;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Applique (ou vérifie avec --check) les droits du compte applicatif : journal d'audit en lecture et ajout seuls.
 */
class ApplyDatabaseGrants extends Command
{
    protected $signature = 'db:grants {role? : compte applicatif (par défaut DB_APP_ROLE)} {--check : vérifie sans rien modifier}';

    protected $description = 'Applique les droits PostgreSQL du compte applicatif (journal d’audit en ajout seul)';

    public function handle(DatabaseGrants $grants): int
    {
        $role = $this->argument('role') ?: $grants->role();
        if ($role === null) {
            $this->error('Aucun compte applicatif : passez son nom ou définissez DB_APP_ROLE.');

            return self::FAILURE;
        }

        try {
            if (! $this->option('check')) {
                foreach ($grants->apply((string) $role) as $sql) {
                    $this->line("  {$sql}");
                }
            } elseif (! $grants->roleExists((string) $role)) {
                throw new RuntimeException("Le rôle PostgreSQL « {$role} » n’existe pas.");
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $ok = true;
        foreach ($grants->check((string) $role) as $table => $privileges) {
            $forbidden = array_keys(array_filter(array_intersect_key($privileges, array_flip(['UPDATE', 'DELETE', 'TRUNCATE']))));
            $missing = array_keys(array_filter(array_intersect_key($privileges, array_flip(['SELECT', 'INSERT'])), fn (bool $v) => ! $v));
            if ($forbidden !== [] || $missing !== []) {
                $ok = false;
                $this->error("{$table} : ".($forbidden !== [] ? 'droits en trop '.implode(', ', $forbidden).' ' : '').($missing !== [] ? 'droits manquants '.implode(', ', $missing) : ''));
            } else {
                $this->info("{$table} : lecture et ajout seulement pour {$role}.");
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
