<?php

namespace App\Modules\Audit\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Droits PostgreSQL du compte applicatif (CDC §6.4) : lecture et écriture sur les tables métier, mais seulement
 * lecture et ajout sur le journal d'audit. Appliqué par `db:grants` et après chaque migration, pour qu'une
 * nouvelle table ou une migration du journal ne laisse jamais de droit en trop.
 *
 * Le compte qui exécute ces ordres doit être propriétaire du schéma (le compte des migrations). Le déclencheur
 * `audit_events_no_update_delete` reste la première barrière ; ces droits en sont la seconde.
 */
class DatabaseGrants
{
    /** Tables en ajout seul pour le compte applicatif. */
    public const APPEND_ONLY = ['audit_events'];

    /** Compte applicatif configuré (DB_APP_ROLE), ou null s'il n'y en a pas (développement avec un seul compte). */
    public function role(): ?string
    {
        $role = trim((string) config('database.app_role', ''));

        return $role !== '' ? $role : null;
    }

    public function roleExists(string $role): bool
    {
        return DB::table('pg_roles')->where('rolname', $role)->exists();
    }

    /** @return list<string> ordres exécutés */
    public function apply(string $role): array
    {
        if (! preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role)) {
            throw new RuntimeException("Nom de rôle invalide : « {$role} ».");
        }
        if (! $this->roleExists($role)) {
            throw new RuntimeException("Le rôle PostgreSQL « {$role} » n’existe pas : créez-le d’abord (voir docs/exploitation.md).");
        }
        if ($role === DB::scalar('select current_user')) {
            throw new RuntimeException('Le compte applicatif doit être distinct du compte qui exécute les migrations.');
        }

        $database = DB::getDatabaseName();
        $statements = [
            "GRANT CONNECT ON DATABASE \"{$database}\" TO {$role}",
            "GRANT USAGE ON SCHEMA public TO {$role}",
            "GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$role}",
            "GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$role}",
            "ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$role}",
            "ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO {$role}",
        ];
        foreach (self::APPEND_ONLY as $table) {
            $statements[] = "REVOKE UPDATE, DELETE, TRUNCATE ON {$table} FROM {$role}";
        }
        foreach ($statements as $sql) {
            DB::statement($sql);
        }

        return $statements;
    }

    /**
     * Droits effectifs du rôle sur les tables en ajout seul : vrai si tout est conforme.
     *
     * @return array<string, array<string, bool>> table => [privilège => accordé]
     */
    public function check(string $role): array
    {
        $out = [];
        foreach (self::APPEND_ONLY as $table) {
            foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'TRUNCATE'] as $privilege) {
                $out[$table][$privilege] = (bool) DB::scalar('select has_table_privilege(?, ?, ?)', [$role, $table, $privilege]);
            }
        }

        return $out;
    }
}
