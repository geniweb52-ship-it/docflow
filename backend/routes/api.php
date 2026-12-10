<?php

use App\Http\Controllers\HealthController;
use App\Modules\Archives\Http\Controllers\BoxController;
use App\Modules\Archives\Http\Controllers\BoxIncidentController;
use App\Modules\Archives\Http\Controllers\FolderController;
use App\Modules\Archives\Http\Controllers\InventoryController;
use App\Modules\Archives\Http\Controllers\LabelController;
use App\Modules\Archives\Http\Controllers\LoanController;
use App\Modules\Archives\Http\Controllers\LocationController;
use App\Modules\Archives\Http\Controllers\MovementController;
use App\Modules\Archives\Http\Controllers\ScanController;
use App\Modules\Audit\Http\Controllers\AuditEventController;
use App\Modules\Documents\Http\Controllers\DocumentCommentController;
use App\Modules\Documents\Http\Controllers\DocumentController;
use App\Modules\Documents\Http\Controllers\DocumentRelationController;
use App\Modules\Documents\Http\Controllers\DocumentShareController;
use App\Modules\Documents\Http\Controllers\FileController;
use App\Modules\Documents\Http\Controllers\ImportBatchController;
use App\Modules\Documents\Http\Controllers\UploadController;
use App\Modules\Identity\Http\Controllers\Admin\RoleController;
use App\Modules\Identity\Http\Controllers\Admin\UserController;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Controllers\InvitationController;
use App\Modules\Identity\Http\Controllers\MeController;
use App\Modules\Notification\Http\Controllers\NotificationController;
use App\Modules\Organization\Http\Controllers\ReferentialAdminController;
use App\Modules\Organization\Http\Controllers\ReferentialController;
use App\Modules\Reporting\Http\Controllers\ConsultationReportController;
use App\Modules\Reporting\Http\Controllers\DashboardController;
use App\Modules\Reporting\Http\Controllers\SearchController;
use App\Modules\Retention\Http\Controllers\DisposalController;
use App\Modules\Retention\Http\Controllers\RetentionController;
use App\Modules\Workflow\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

/*
| API REST DocFlow — préfixe /api/v1 (CDC §5.3). Le cookie CSRF s'obtient sur GET /sanctum/csrf-cookie.
| Toute route authentifiée passe par : session Sanctum, durée de vie de session, 60 requêtes/minute.
*/

Route::get('health', HealthController::class)->withoutMiddleware('throttle:api')->name('health');

Route::middleware('throttle:login')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/mfa', [AuthController::class, 'mfa']);
    Route::post('auth/invitation/check', [InvitationController::class, 'check']);
    Route::post('auth/invitation', [InvitationController::class, 'accept'])->name('invitation.accept');
});

// Contenu d'un fichier : seule la signature (5 minutes, délivrée par GET files/{version}/{mode}) en autorise l'accès
Route::get('files/{version}/{mode}/content', [FileController::class, 'content'])
    ->whereUuid('version')->whereIn('mode', ['preview', 'download'])
    ->middleware('signed:relative')->name('files.content');

Route::middleware(['auth:sanctum', 'session.valid'])->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);

    // Profil : accessible même si la MFA obligatoire n'est pas encore activée
    Route::get('me', [MeController::class, 'show']);
    Route::get('me/sessions', [MeController::class, 'sessions']);
    Route::delete('me/sessions/{session}', [MeController::class, 'revokeSession'])->where('session', '[a-f0-9]{64}');
    Route::post('me/mfa/setup', [MeController::class, 'mfaSetup']);
    Route::post('me/mfa/confirm', [MeController::class, 'mfaConfirm']);
    Route::post('me/password', [MeController::class, 'password']);
    Route::patch('me/preferences', [MeController::class, 'preferences']);

    Route::middleware('mfa.enrolled')->group(function () {
        Route::get('reports/dashboard', DashboardController::class);
        Route::get('reports/dashboard/export', [DashboardController::class, 'export']);
        Route::get('search', [SearchController::class, 'index']);
        Route::get('reports/search/export', [SearchController::class, 'export']);
        Route::get('reports/consultations/export', [ConsultationReportController::class, 'export']);
        Route::get('tasks', [TaskController::class, 'index']);
        Route::get('services', [ReferentialController::class, 'services']);
        Route::get('confidentiality-levels', [ReferentialController::class, 'confidentialityLevels']);
        Route::get('document-types', [ReferentialController::class, 'documentTypes']);
        Route::get('classification', [ReferentialController::class, 'classification']);
        Route::get('uploads/config', [ReferentialController::class, 'uploadConfig']);

        Route::get('documents', [DocumentController::class, 'index']);
        Route::get('documents/export', [DocumentController::class, 'export']);
        Route::post('documents', [DocumentController::class, 'store']);
        Route::get('documents/{document}', [DocumentController::class, 'show'])->whereUuid('document');
        Route::patch('documents/{document}', [DocumentController::class, 'update'])->whereUuid('document');
        Route::get('documents/{document}/ocr-text', [DocumentController::class, 'ocrText'])->whereUuid('document');
        Route::post('documents/{document}/versions', [DocumentController::class, 'storeVersion'])->whereUuid('document');
        Route::post('documents/{document}/relations', [DocumentRelationController::class, 'store'])->whereUuid('document');
        Route::delete('documents/{document}/relations/{relation}', [DocumentRelationController::class, 'destroy'])->whereUuid(['document', 'relation']);
        Route::get('documents/shared-with-me', [DocumentShareController::class, 'received']);
        Route::get('documents/{document}/shares', [DocumentShareController::class, 'index'])->whereUuid('document');
        Route::get('documents/{document}/share-candidates', [DocumentShareController::class, 'candidates'])->whereUuid('document');
        Route::post('documents/{document}/shares', [DocumentShareController::class, 'store'])->whereUuid('document');
        Route::delete('shares/{share}', [DocumentShareController::class, 'revoke'])->whereUuid('share');
        Route::get('documents/{document}/comments', [DocumentCommentController::class, 'index'])->whereUuid('document');
        Route::post('documents/{document}/comments', [DocumentCommentController::class, 'store'])->whereUuid('document');
        Route::delete('comments/{comment}', [DocumentCommentController::class, 'destroy'])->whereUuid('comment');
        Route::get('import-batches', [ImportBatchController::class, 'index']);
        Route::post('import-batches', [ImportBatchController::class, 'store']);
        Route::get('import-batches/{batch}', [ImportBatchController::class, 'show'])->whereUuid('batch');
        Route::post('import-batches/{batch}/items/{item}', [ImportBatchController::class, 'upload'])->whereUuid(['batch', 'item']);
        Route::post('import-batches/{batch}/close', [ImportBatchController::class, 'close'])->whereUuid('batch');
        Route::get('import-batches/{batch}/report', [ImportBatchController::class, 'report'])->whereUuid('batch');
        Route::get('retention/rules', [RetentionController::class, 'rules']);
        Route::get('retention/due', [RetentionController::class, 'due']);
        Route::get('retention/due/export', [RetentionController::class, 'exportDue']);
        Route::get('disposals', [DisposalController::class, 'index']);
        Route::post('disposals', [DisposalController::class, 'store']);
        Route::post('disposals/{disposal}/{decision}', [DisposalController::class, 'decide'])->whereUuid('disposal')->whereIn('decision', ['approve', 'reject', 'execute']);
        Route::get('disposals/{disposal}/bordereau.pdf', [DisposalController::class, 'bordereau'])->whereUuid('disposal');
        Route::post('uploads', [UploadController::class, 'store']);
        Route::put('uploads/{upload}/chunks/{number}', [UploadController::class, 'chunk'])->whereUuid('upload')->whereNumber('number');
        Route::get('files/{version}/{mode}', [FileController::class, 'link'])->whereUuid('version')->whereIn('mode', ['preview', 'download']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read', [NotificationController::class, 'read']);

        Route::get('locations', [LocationController::class, 'index']);
        Route::post('locations', [LocationController::class, 'store']);
        Route::patch('locations/{location}', [LocationController::class, 'update'])->whereUuid('location');

        Route::get('boxes', [BoxController::class, 'index']);
        Route::get('boxes/export', [BoxController::class, 'export']);
        Route::post('boxes', [BoxController::class, 'store']);
        Route::get('boxes/{box}', [BoxController::class, 'show'])->whereUuid('box');
        Route::patch('boxes/{box}', [BoxController::class, 'update'])->whereUuid('box');
        Route::post('boxes/{box}/status', [BoxController::class, 'status'])->whereUuid('box');
        Route::post('boxes/{box}/folders', [BoxController::class, 'storeFolder'])->whereUuid('box');
        Route::post('boxes/{box}/incidents', [BoxIncidentController::class, 'store'])->whereUuid('box');
        Route::post('incidents/{incident}/resolve', [BoxIncidentController::class, 'resolve'])->whereUuid('incident');
        Route::get('boxes/{box}/qr.svg', [LabelController::class, 'qr'])->whereUuid('box');
        Route::get('boxes/{box}/label.pdf', [LabelController::class, 'single'])->whereUuid('box');
        Route::post('labels/batch', [LabelController::class, 'batch']);
        Route::get('movements', [MovementController::class, 'index']);
        Route::get('movements/export', [MovementController::class, 'export']);
        Route::post('movements', [MovementController::class, 'store']);
        Route::get('loans', [LoanController::class, 'index']);
        Route::get('loans/export', [LoanController::class, 'export']);
        Route::post('loans', [LoanController::class, 'store']);
        Route::post('loans/remind-overdue', [LoanController::class, 'remindOverdue']);
        Route::post('loans/{loan}/{action}', [LoanController::class, 'transition'])->whereUuid('loan')->whereIn('action', ['approve', 'reject', 'checkout', 'return']);
        Route::get('inventories', [InventoryController::class, 'index']);
        Route::post('inventories', [InventoryController::class, 'store']);
        Route::get('inventories/{inventory}', [InventoryController::class, 'show'])->whereUuid('inventory');
        Route::post('inventories/{inventory}/findings', [InventoryController::class, 'scan'])->whereUuid('inventory');
        Route::post('inventories/{inventory}/close', [InventoryController::class, 'close'])->whereUuid('inventory');
        Route::get('inventories/{inventory}/report', [InventoryController::class, 'report'])->whereUuid('inventory');
        Route::get('folders/{folder}', [FolderController::class, 'show'])->whereUuid('folder');
        Route::patch('folders/{folder}', [FolderController::class, 'update'])->whereUuid('folder');
        Route::get('scan/{code}', ScanController::class)->where('code', '[A-Za-z0-9-]{1,40}');

        Route::get('audit-events', [AuditEventController::class, 'index']);
        Route::get('audit-events/facets', [AuditEventController::class, 'facets']);
        Route::get('audit-events/verify', [AuditEventController::class, 'verify']);
        Route::get('audit-events/export', [AuditEventController::class, 'export']);

        Route::prefix('admin')->group(function () {
            Route::get('roles', [RoleController::class, 'index']);
            Route::post('services', [ReferentialAdminController::class, 'storeService']);
            Route::post('document-types', [ReferentialAdminController::class, 'storeDocumentType']);
            Route::post('classification', [ReferentialAdminController::class, 'storeClassification']);
            Route::patch('services/{service}', [ReferentialAdminController::class, 'updateService'])->whereUuid('service');
            Route::patch('document-types/{documentType}', [ReferentialAdminController::class, 'updateDocumentType'])->whereUuid('documentType');
            Route::patch('classification/{node}', [ReferentialAdminController::class, 'updateClassification'])->whereUuid('node');
            Route::post('retention-rules', [ReferentialAdminController::class, 'storeRetentionRule']);
            Route::patch('retention-rules/{rule}', [ReferentialAdminController::class, 'updateRetentionRule'])->whereUuid('rule');
            Route::get('history/{type}/{id}', [ReferentialAdminController::class, 'history'])->whereIn('type', ['services', 'document-types', 'classification', 'retention-rules'])->whereUuid('id');
            Route::get('users', [UserController::class, 'index']);
            Route::post('users', [UserController::class, 'store']);
            Route::patch('users/{user}', [UserController::class, 'update']);
            Route::post('users/{user}/invitation', [UserController::class, 'invite']);
            Route::post('users/{user}/{action}', [UserController::class, 'action'])->whereIn('action', ['suspend', 'reactivate', 'reset-mfa']);
        });
    });
});
