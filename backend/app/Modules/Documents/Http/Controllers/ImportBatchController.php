<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Models\Folder;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Documents\Http\Requests\StoreImportBatchRequest;
use App\Modules\Documents\Http\Resources\ImportBatchResource;
use App\Modules\Documents\Jobs\ProcessDocumentVersion;
use App\Modules\Documents\Models\ImportBatch;
use App\Modules\Documents\Models\ImportBatchItem;
use App\Modules\Documents\Services\DocumentDeposit;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Identity\Models\User;
use App\Support\Http\ListQuery;
use App\Support\Http\Problem;
use App\Support\Http\TabularExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Import par lot (DIG-008) : un lot fixe les paramètres communs et la liste des fichiers attendus ;
 * chaque fichier est ensuite envoyé séparément. Un lot interrompu se reprend : les fichiers déjà importés
 * ou reconnus comme doublons sont refusés, les autres peuvent être renvoyés. Un lot n'est visible
 * que de son auteur ; le rapport CSV donne le résultat de chaque fichier.
 */
class ImportBatchController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly DocumentFiles $files) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->creator($request);

        return response()->json(ListQuery::paginate(
            $request,
            ImportBatch::query()->where('created_by', $user->id)->with(ImportBatchResource::WITH)->withCount(ImportBatchResource::counts()),
            ImportBatchResource::class,
            sorts: ['created_at' => 'created_at', 'reference' => 'reference'],
            searchable: ['reference', 'label'],
            defaultSort: '-created_at',
        ));
    }

    public function store(StoreImportBatchRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $this->creator($request);
        $level = ConfidentialityLevel::query()->where('code', $data['confidentiality'])->firstOrFail();

        if (! DocumentDeposit::inScope($user, $data['service_id'], $level)) {
            return Problem::response(403, 'Accès non autorisé', 'Ce service ou ce niveau de confidentialité est hors de votre périmètre.');
        }
        if (isset($data['folder_id']) && ! Folder::query()->findOrFail($data['folder_id'])->box->isVisibleTo($user)) {
            return Problem::invalid(['folder_id' => ['Dossier introuvable.']]);
        }

        $batch = DB::transaction(function () use ($data, $level) {
            $batch = ImportBatch::query()->create([
                'reference' => ImportBatch::referenceFor((int) now()->year, (int) DB::scalar("select nextval('import_batch_number_seq')")),
                'label' => trim($data['label']),
                'status' => ImportBatch::OPEN,
                'document_type_id' => $data['document_type_id'],
                'service_id' => $data['service_id'],
                'confidentiality_level_id' => $level->id,
                'folder_id' => $data['folder_id'] ?? null,
                'document_date' => $data['date'],
                'metadata' => array_map(fn ($v) => trim((string) $v), $data['metadata'] ?? []),
            ]);
            foreach (array_values($data['files']) as $i => $file) {
                $error = DocumentFiles::extensionError($file['name']);
                $batch->items()->create([
                    'position' => $i + 1,
                    'file_name' => $file['name'],
                    'size' => (int) $file['size'],
                    'title' => trim($file['title']),
                    'status' => $error === null ? ImportBatchItem::PENDING : ImportBatchItem::FAILED,
                    'error' => $error,
                ]);
            }
            $this->audit->record('import.create', $batch, context: ['libelle' => $batch->label, 'fichiers' => count($data['files'])]);

            return $batch;
        });

        return $this->detail($batch)->setStatusCode(201);
    }

    public function show(Request $request, ImportBatch $batch): JsonResponse
    {
        $this->owned($request, $batch);

        return $this->detail($batch);
    }

    /** Envoi d'un fichier attendu : import, doublon (sans création de document) ou erreur. */
    public function upload(Request $request, ImportBatch $batch, ImportBatchItem $item, DocumentDeposit $deposit): JsonResponse
    {
        $user = $this->owned($request, $batch);
        abort_unless($item->import_batch_id === $batch->id, 404);
        if (! $batch->isOpen()) {
            return Problem::response(409, 'Lot clos', 'Ce lot est clos : il ne reçoit plus de fichier.');
        }
        if ($item->isDone()) {
            return Problem::response(409, 'Fichier déjà traité', 'Fichier déjà traité dans ce lot.');
        }
        if (($error = DocumentFiles::extensionError($item->file_name)) !== null) {
            return Problem::invalid(['file' => [$error]]);
        }
        $maxKb = (int) ceil((int) config('docflow.uploads.max_size') / 1024);
        $data = $request->validate([
            'file' => ['required_without:upload_id', 'nullable', 'file', "max:{$maxKb}"],
            'upload_id' => ['required_without:file', 'nullable', 'uuid'],
        ], [
            'file.max' => 'Fichier trop volumineux.',
            '*.required_without' => 'Fichier manquant.',
        ]);

        try {
            $file = $this->files->receive($request->file('file'), $data['upload_id'] ?? null, $item->file_name, $user);
        } catch (ValidationException $e) {
            $item->update(['status' => ImportBatchItem::FAILED, 'error' => collect($e->errors())->flatten()->first(), 'processed_at' => now()]);
            throw $e;
        }

        try {
            if (filesize($file['path']) !== $item->size) {
                $item->update(['status' => ImportBatchItem::FAILED, 'error' => 'Le fichier reçu ne correspond pas au fichier attendu (taille différente).', 'processed_at' => now()]);

                return Problem::invalid(['file' => [(string) $item->error]]);
            }
            $version = DB::transaction(function () use ($batch, $item, $file, $user, $deposit) {
                $item = ImportBatchItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
                if ($item->isDone()) {
                    return null;
                }
                $sha256 = (string) hash_file('sha256', $file['path']);
                $duplicate = DocumentDeposit::duplicateOf($sha256);
                if ($duplicate !== null) {
                    $item->update(['status' => ImportBatchItem::DUPLICATE, 'sha256' => $sha256, 'duplicate_of_id' => $duplicate->id, 'error' => null, 'processed_at' => now()]);

                    return false;
                }
                [$document, $version] = $deposit->create($user, $batch->type, $batch->level, [
                    'title' => $item->title,
                    'service_id' => $batch->service_id,
                    'folder_id' => $batch->folder_id,
                    'date' => $batch->document_date->toDateString(),
                    'metadata' => $batch->metadata,
                ], $file['path'], $item->file_name, ['lot' => $batch->reference]);
                $item->update(['status' => ImportBatchItem::IMPORTED, 'sha256' => $sha256, 'document_id' => $document->id, 'error' => null, 'processed_at' => now()]);

                return $version;
            });
        } finally {
            ($file['cleanup'])();
        }

        if ($version === null) {
            return Problem::response(409, 'Fichier déjà traité', 'Fichier déjà traité dans ce lot.');
        }
        if ($version !== false) {
            ProcessDocumentVersion::dispatchAfterResponse($version->id);
        }

        return response()->json(['data' => self::item($item->fresh(['document', 'duplicateOf']))]);
    }

    public function close(Request $request, ImportBatch $batch): JsonResponse
    {
        $this->owned($request, $batch);
        if (! $batch->isOpen()) {
            return Problem::response(409, 'Lot clos', 'Ce lot est déjà clos.');
        }
        $counts = $batch->items()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $batch->update(['status' => ImportBatch::CLOSED, 'closed_at' => now()]);
        $this->audit->record('import.close', $batch, context: [
            'importes' => (int) ($counts[ImportBatchItem::IMPORTED] ?? 0),
            'doublons' => (int) ($counts[ImportBatchItem::DUPLICATE] ?? 0),
            'erreurs' => (int) ($counts[ImportBatchItem::FAILED] ?? 0),
            'non_envoyes' => (int) ($counts[ImportBatchItem::PENDING] ?? 0),
        ]);

        return $this->detail($batch);
    }

    public function report(Request $request, ImportBatch $batch): Response
    {
        $this->owned($request, $batch);
        $items = $batch->items()->orderBy('position')->with(['document', 'duplicateOf'])->get();

        return TabularExport::download($request, "{$batch->reference}-rapport", ['N°', 'Fichier', 'Taille (octets)', 'Intitulé', 'Résultat', 'Document créé', 'Doublon de', 'Erreur', 'Traité le'],
            $items->map(fn (ImportBatchItem $i) => [
                (int) $i->position, $i->file_name, (int) $i->size, $i->title, ImportBatchItem::LABELS[$i->status],
                $i->document?->reference, $i->duplicateOf?->reference, $i->error, $i->processed_at?->format('d/m/Y H:i'),
            ]), 'Rapport');
    }

    /** @return array<string, mixed> */
    public static function item(ImportBatchItem $i): array
    {
        return [
            'id' => $i->id,
            'position' => $i->position,
            'file_name' => $i->file_name,
            'size' => $i->size,
            'title' => $i->title,
            'status' => $i->status,
            'error' => $i->error,
            'document' => $i->document !== null ? ['id' => $i->document->id, 'reference' => $i->document->reference] : null,
            'duplicate_of' => $i->duplicateOf !== null ? ['id' => $i->duplicateOf->id, 'reference' => $i->duplicateOf->reference] : null,
            'processed_at' => $i->processed_at?->toIso8601String(),
        ];
    }

    private function creator(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('document.create'), 403);

        return $user;
    }

    /** Un lot d'un autre utilisateur répond comme un lot inexistant. */
    private function owned(Request $request, ImportBatch $batch): User
    {
        $user = $this->creator($request);
        abort_unless($batch->created_by === $user->id, 404);

        return $user;
    }

    private function detail(ImportBatch $batch): JsonResponse
    {
        $batch = ImportBatch::query()->with([...ImportBatchResource::WITH, 'items' => fn ($q) => $q->orderBy('position')->with(['document', 'duplicateOf'])])->findOrFail($batch->id);

        return response()->json(['data' => [
            ...(new ImportBatchResource($batch))->resolve(request()),
            'items' => $batch->items->map(fn (ImportBatchItem $i) => self::item($i))->values(),
        ]]);
    }
}
