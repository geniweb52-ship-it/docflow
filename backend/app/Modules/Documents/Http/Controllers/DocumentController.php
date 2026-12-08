<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Models\Folder;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Http\Requests\StoreDocumentRequest;
use App\Modules\Documents\Http\Requests\StoreDocumentVersionRequest;
use App\Modules\Documents\Http\Resources\DocumentResource;
use App\Modules\Documents\Http\Resources\DocumentSummaryResource;
use App\Modules\Documents\Jobs\ProcessDocumentVersion;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Services\DocumentDeposit;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Support\Http\ListQuery;
use App\Support\Http\Problem;
use App\Support\Http\TabularExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documents numériques (DIG-001 à DIG-005) : liste filtrée par périmètre, export, dépôt, fiche,
 * validation / gel juridique et nouvelles versions. Tout fichier déposé passe en quarantaine.
 */
class DocumentController extends Controller
{
    public const FILTERS = [
        'type' => ['nullable', 'uuid'],
        'service' => ['nullable', 'uuid'],
        'status' => ['nullable', 'string', 'max:12'],
        'confidentiality' => ['nullable', 'string', 'max:20'],
        'folder' => ['nullable', 'uuid'],
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly DocumentFiles $files) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('document.view'), 403);
        $request->validate(self::FILTERS);

        return response()->json(ListQuery::paginate(
            $request,
            $this->filtered($request)->with(DocumentSummaryResource::WITH),
            DocumentSummaryResource::class,
            sorts: [
                'reference' => 'reference',
                'title' => 'title',
                'date' => 'document_date',
                'updated_at' => 'updated_at',
                'type' => fn (Builder $q, string $dir) => $q->orderBy(DocumentType::query()->select('label')->whereColumn('document_types.id', 'documents.document_type_id'), $dir),
                'service' => fn (Builder $q, string $dir) => $q->orderBy(Service::query()->select('name')->whereColumn('services.id', 'documents.service_id'), $dir),
                'size' => fn (Builder $q, string $dir) => $q->orderBy(DocumentVersion::query()->select('size')->whereColumn('document_versions.document_id', 'documents.id')->where('is_current', true)->limit(1), $dir),
            ],
            searchable: ['reference', 'title'],
            defaultSort: '-updated_at',
        ));
    }

    public function export(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('document.view') && $user->can('export.run'), 403);
        $request->validate(self::FILTERS);

        $documents = $this->filtered($request)->with(DocumentSummaryResource::WITH)->orderBy('reference')->get();
        $this->audit->record('export.run', 'report', context: ['export' => 'documents', 'lignes' => $documents->count()], objectReference: 'documents');

        return TabularExport::download($request, 'documents', ['Référence', 'Intitulé', 'Type', 'Service', 'Confidentialité', 'Statut', 'Version', 'Année', 'Mots-clés'],
            $documents->map(fn (Document $d) => [
                $d->reference, $d->title, $d->type->label, $d->service->name, $d->level->label, $d->status,
                (int) ($d->currentVersion->version_no ?? 1), $d->document_date->year, implode(', ', $d->keywords ?? []),
            ]), 'Documents');
    }

    public function store(StoreDocumentRequest $request, DocumentDeposit $deposit): JsonResponse
    {
        $data = $request->validated();
        /** @var User $user */
        $user = $request->user();
        $level = ConfidentialityLevel::query()->where('code', $data['confidentiality'])->firstOrFail();

        if (! DocumentDeposit::inScope($user, $data['service_id'], $level)) {
            return Problem::response(403, 'Accès non autorisé', 'Ce service ou ce niveau de confidentialité est hors de votre périmètre.');
        }
        if (isset($data['folder_id']) && ! Folder::query()->findOrFail($data['folder_id'])->box->isVisibleTo($user)) {
            return Problem::invalid(['folder_id' => ['Dossier introuvable.']]);
        }

        $file = $this->files->receive($request->file('file'), $data['upload_id'] ?? null, $data['original_name'] ?? null, $user);
        /** @var DocumentType $type */
        $type = DocumentType::query()->findOrFail($data['document_type_id']);

        try {
            [$document, $version, $duplicate] = $deposit->create($user, $type, $level, $data, $file['path'], $file['name']);
        } finally {
            ($file['cleanup'])();
        }

        ProcessDocumentVersion::dispatchAfterResponse($version->id);
        $document->load(DocumentSummaryResource::WITH);

        return response()->json(['data' => [
            ...(new DocumentSummaryResource($document))->resolve($request),
            'duplicate_of' => $duplicate,
        ]], 201);
    }

    public function show(Request $request, Document $document): JsonResponse
    {
        [$user, $shared] = $this->readable($request, $document);
        if ($shared) {
            // Consultation hors périmètre grâce à un partage (GED-005) : toujours journalisée
            $this->audit->record('document.view', $document, context: ['acces' => 'partage'], actor: $user);
        } elseif (in_array($document->level->code, ['confidentiel', 'secret'], true)) {
            $this->audit->record('document.view', $document, actor: $user);
        }
        $request->attributes->set('document_access', $shared ? 'partage' : 'perimetre');

        return $this->detail($document);
    }

    public function update(Request $request, Document $document): JsonResponse
    {
        $user = $this->visible($request, $document);
        abort_unless($user->can('document.create'), 403);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:3', 'max:250'],
            'status' => ['sometimes', 'in:'.Document::STATUS_VALID],
            'legal_hold' => ['sometimes', 'boolean'],
            'keywords' => ['sometimes', 'array', 'max:20'],
            'keywords.*' => ['string', 'max:60'],
            'reason' => ['required_with:legal_hold', 'nullable', 'string', 'min:5', 'max:500'],
        ], [
            'title.*' => 'Intitulé obligatoire.',
            'status.in' => 'Transition impossible.',
            'reason.*' => 'Indiquez le motif (5 caractères minimum).',
        ]);

        if (array_key_exists('legal_hold', $data) && ! $user->can('disposal.approve')) {
            abort(403);
        }
        if ($document->legal_hold && ! array_key_exists('legal_hold', $data)) {
            return Problem::response(409, 'Gel juridique', 'Ce document est sous gel juridique : il ne peut pas être modifié.');
        }
        if (($data['status'] ?? null) === Document::STATUS_VALID && $document->status !== Document::STATUS_DRAFT) {
            return Problem::response(409, 'Transition impossible', $document->status === Document::STATUS_QUARANTINE
                ? 'Le document est encore en quarantaine.'
                : 'Seul un brouillon peut être validé.');
        }

        $previousKeywords = $document->keywords ?? [];
        if (array_key_exists('keywords', $data)) {
            $data['keywords'] = Document::cleanKeywords($data['keywords']);
        }
        $changes = array_intersect_key($data, array_flip(['title', 'status', 'legal_hold', 'keywords']));
        $document->update($changes);
        $this->audit->record('document.update', $document, context: array_filter([
            'intitule' => $changes['title'] ?? null,
            'statut' => $changes['status'] ?? null,
            'gel_juridique' => array_key_exists('legal_hold', $changes) ? ($changes['legal_hold'] ? 'oui' : 'non') : null,
            'mots_cles' => array_key_exists('keywords', $changes) ? (implode(', ', $previousKeywords) ?: '—').' → '.(implode(', ', $changes['keywords']) ?: '—') : null,
            'motif' => $data['reason'] ?? null,
        ], fn ($v) => $v !== null));

        return $this->detail($document);
    }

    public function storeVersion(StoreDocumentVersionRequest $request, Document $document): JsonResponse
    {
        $user = $this->visible($request, $document);
        if ($document->legal_hold) {
            return Problem::response(409, 'Gel juridique', 'Ce document est sous gel juridique : il ne peut pas être modifié.');
        }
        if ($document->status === Document::STATUS_QUARANTINE) {
            return Problem::response(409, 'Transition impossible', 'Le document est encore en quarantaine.');
        }
        $data = $request->validated();
        $file = $this->files->receive($request->file('file'), $data['upload_id'] ?? null, $data['original_name'] ?? null, $user);

        try {
            $version = DB::transaction(function () use ($document, $file, $data, $user) {
                Document::query()->whereKey($document->id)->lockForUpdate()->first();
                $version = $this->files->storeVersion($document, $file['path'], $file['name'], $data['comment'], $user);
                $document->forceFill(['status' => Document::STATUS_QUARANTINE])->save();
                $this->audit->record('document.version', $document, context: ['version' => $version->version_no, 'commentaire' => $data['comment']]);

                return $version;
            });
        } finally {
            ($file['cleanup'])();
        }

        ProcessDocumentVersion::dispatchAfterResponse($version->id);

        return $this->detail($document)->setStatusCode(201);
    }

    /**
     * Documents du périmètre, filtrés (CDC §6.2 : le périmètre s'applique avant tout autre filtre).
     *
     * @return Builder<Document>
     */
    private function filtered(Request $request): Builder
    {
        /** @var User $user */
        $user = $request->user();

        return Document::query()->visibleTo($user)
            ->when($request->query('type'), fn (Builder $q, $v) => $q->where('document_type_id', $v))
            ->when($request->query('service'), fn (Builder $q, $v) => $q->where('service_id', $v))
            ->when($request->query('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($request->query('folder'), fn (Builder $q, $v) => $q->where('folder_id', $v))
            ->when($request->query('confidentiality'), fn (Builder $q, $v) => $q->whereHas('level', fn (Builder $l) => $l->where('code', $v)));
    }

    /** Un document hors périmètre répond comme un document inexistant (403 « Accès non autorisé. »). */
    /**
     * Texte OCR de la version courante (DIG-007), servi à part car il peut être long. Même règle que la fiche :
     * la lecture du texte d'un document confidentiel ou secret est journalisée.
     */
    public function ocrText(Request $request, Document $document): JsonResponse
    {
        [$user] = $this->readable($request, $document);
        $current = $document->versions()->where('is_current', true)->first();
        abort_if($current === null, 404);
        if ($current->ocr_text !== null && in_array($document->level->code, ['confidentiel', 'secret'], true)) {
            $this->audit->record('document.ocr_text', $document, actor: $user);
        }

        return response()->json(['data' => [
            'status' => $current->ocr_status,
            'text' => $current->ocr_text,
            'language' => $current->ocr_language,
            'engine' => $current->ocr_engine,
            'processed_at' => $current->ocr_processed_at?->toIso8601ZuluString(),
            'error' => $current->ocr_error,
        ]]);
    }

    private function visible(Request $request, Document $document): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('document.view') && $document->isVisibleTo($user), 403);

        return $user;
    }

    /**
     * Lecture seule : périmètre, ou à défaut partage en vigueur (GED-005).
     *
     * @return array{0: User, 1: bool} utilisateur, et vrai si l'accès vient d'un partage
     */
    private function readable(Request $request, Document $document): array
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('document.view'), 403);
        if ($document->isVisibleTo($user)) {
            return [$user, false];
        }
        abort_unless($document->isSharedWith($user), 403);

        return [$user, true];
    }

    private function detail(Document $document): JsonResponse
    {
        return (new DocumentResource($document->fresh(DocumentResource::WITH)))->response();
    }
}
