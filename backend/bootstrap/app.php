<?php

use App\Http\Middleware\RejectMalformedJson;
use App\Http\Middleware\SecurityHeaders;
use App\Modules\Archives\Console\RemindOverdueLoans;
use App\Modules\Audit\Console\ApplyDatabaseGrants;
use App\Modules\Audit\Console\VerifyAuditChain;
use App\Modules\Documents\Console\RunPendingOcr;
use App\Modules\Documents\Console\VerifyDocumentIntegrity;
use App\Modules\Identity\Console\InstallDocFlow;
use App\Modules\Identity\Console\ReviewInactiveAccounts;
use App\Modules\Identity\Console\SeedDemoData;
use App\Modules\Identity\Console\ShowTotpCode;
use App\Modules\Identity\Http\Middleware\EnsureSessionIsValid;
use App\Modules\Identity\Http\Middleware\RequireMfaEnrolment;
use App\Modules\Reporting\Console\ExportReversibility;
use App\Modules\Retention\Console\NotifyRetentionDue;
use App\Support\Http\ProblemRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([VerifyAuditChain::class, ApplyDatabaseGrants::class, ShowTotpCode::class, RemindOverdueLoans::class, VerifyDocumentIntegrity::class, NotifyRetentionDue::class, RunPendingOcr::class, ExportReversibility::class, ReviewInactiveAccounts::class, InstallDocFlow::class, SeedDemoData::class])
    ->withMiddleware(function (Middleware $middleware): void {
        // Session SPA par cookie et protection CSRF (Sanctum) pour les requêtes du frontend
        $middleware->statefulApi();
        $middleware->api(prepend: [RejectMalformedJson::class]);
        $middleware->throttleApi('api');
        $middleware->alias([
            'session.valid' => EnsureSessionIsValid::class,
            'mfa.enrolled' => RequireMfaEnrolment::class,
        ]);
        $middleware->append(SecurityHeaders::class);
        // Pas de page de connexion côté API : un invité reçoit toujours un 401 JSON, jamais une redirection
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Toutes les erreurs de l'API au format RFC 9457 (CDC §5.4)
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/*', 'sanctum/*')
            ? ProblemRenderer::render($e)
            : null);
    })->create();
