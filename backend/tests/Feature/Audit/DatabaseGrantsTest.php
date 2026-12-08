<?php

use App\Modules\Audit\Services\DatabaseGrants;
use Illuminate\Support\Facades\DB;

it('donne au compte applicatif la lecture et l’ajout seuls sur le journal d’audit', function () {
    // Tout se passe dans la transaction du test, annulée à la fin. Sans droit de créer un rôle,
    // on prend un rôle prédéfini de PostgreSQL, sans droit sur nos tables au départ.
    $role = 'docflow_test_app';
    if ((bool) DB::scalar('select rolsuper or rolcreaterole from pg_roles where rolname = current_user')) {
        DB::statement("CREATE ROLE {$role} NOLOGIN");
    } else {
        $role = 'pg_monitor';
    }

    $this->artisan('db:grants', ['role' => $role])
        ->expectsOutputToContain("audit_events : lecture et ajout seulement pour {$role}.")
        ->assertSuccessful();

    expect(app(DatabaseGrants::class)->check($role))->toBe(['audit_events' => [
        'SELECT' => true, 'INSERT' => true, 'UPDATE' => false, 'DELETE' => false, 'TRUNCATE' => false,
    ]])
        ->and((bool) DB::scalar("select has_table_privilege(?, 'documents', 'UPDATE')", [$role]))->toBeTrue();

    // Un droit ajouté à la main est signalé par --check
    DB::statement("GRANT UPDATE ON audit_events TO {$role}");
    $this->artisan('db:grants', ['role' => $role, '--check' => true])
        ->expectsOutputToContain('droits en trop UPDATE')
        ->assertFailed();
});

it('refuse un rôle inconnu ou mal nommé', function () {
    $this->artisan('db:grants', ['role' => 'role_absent_xyz'])->expectsOutputToContain('n’existe pas')->assertFailed();
    $this->artisan('db:grants', ['role' => 'x; drop table users'])->expectsOutputToContain('Nom de rôle invalide')->assertFailed();
    $this->artisan('db:grants')->expectsOutputToContain('DB_APP_ROLE')->assertFailed();
});
