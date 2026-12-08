<?php

namespace App\Providers;

use App\Modules\Archives\BoxPolicy;
use App\Modules\Archives\LocationPolicy;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Audit\AuditEventPolicy;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\DatabaseGrants;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\UserPolicy;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Arborescence du Store chargée une fois par requête (chemins, capacités, occupation)
        $this->app->scoped(LocationTree::class);
    }

    public function boot(): void
    {
        // Erreurs de développement visibles : attributs inconnus, chargements paresseux en boucle
        Model::shouldBeStrict(! $this->app->isProduction());

        // Derrière un proxy TLS (Render, Vercel) : schéma HTTPS et adresse du client lus dans les en-têtes X-Forwarded-*
        $proxies = (string) config('docflow.trusted_proxies');
        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(AuditEvent::class, AuditEventPolicy::class);
        Gate::policy(Location::class, LocationPolicy::class);
        Gate::policy(Box::class, BoxPolicy::class);

        // Documentation de l'API (/docs/api) : libre en local, réservée à l'administration ailleurs
        Gate::define('viewApiDocs', fn (User $user): bool => $user->can('admin.access'));
        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi): void {
            $openApi->secure(SecurityScheme::apiKey('cookie', (string) config('session.cookie'))
                ->setDescription('Cookie de session obtenu par POST /api/v1/auth/login (Sanctum, mode SPA). Les requêtes qui modifient des données portent aussi l’en-tête X-XSRF-TOKEN.'));
        });

        // Après chaque migration, le compte applicatif retrouve ses droits : journal d'audit en ajout seul (CDC §6.4)
        Event::listen(MigrationsEnded::class, function (): void {
            $grants = app(DatabaseGrants::class);
            $role = $grants->role();
            // Rien à faire si les migrations tournent sous le compte applicatif lui-même (installation à un seul compte)
            if ($role !== null && $grants->roleExists($role) && $role !== DB::scalar('select current_user')) {
                $grants->apply($role);
            }
        });

        // Mots de passe : 12 caractères minimum, refusés s'ils figurent dans une fuite connue (CDC §6.1).
        // La vérification interroge Have I Been Pwned par k-anonymat (5 premiers caractères du SHA-1 seulement).
        Password::defaults(function () {
            $rule = Password::min(12)->max(200);

            return config('docflow.password_check_breaches') ? $rule->uncompromised() : $rule;
        });

        // Limitation de débit (CDC §5.4) : 60 requêtes par minute et par utilisateur, 5 tentatives de connexion par minute
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('docflow.api_rate_per_minute'))->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.self::attemptSubject($request).'|'.$request->ip()),
            // Plafond par adresse IP, assez large pour un bureau derrière une seule adresse (tous les agents à 8 h)
            Limit::perMinute(100)->by('login-ip:'.$request->ip()),
        ]);
    }

    /**
     * Ce que l'on compte : l'identifiant pour la connexion, le courriel pour l'invitation, la session pour le code MFA
     * (la requête MFA ne porte pas d'identifiant). Sans cela, tous les codes MFA d'une même adresse IP partageraient
     * un seul compteur de 5 essais par minute.
     */
    private static function attemptSubject(Request $request): string
    {
        $subject = $request->input('username') ?: $request->input('email');
        if (is_string($subject) && $subject !== '') {
            return mb_strtolower($subject);
        }

        return $request->hasSession() ? 'session:'.$request->session()->getId() : '';
    }
}
