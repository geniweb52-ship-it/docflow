<?php

namespace App\Modules\Documents\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Création d'un document et de sa version initiale (DIG-001 à DIG-003), commune au dépôt unitaire
 * et à l'import par lot. Le fichier part en quarantaine ; l'analyse est lancée par l'appelant.
 */
class DocumentDeposit
{
    public function __construct(private readonly DocumentFiles $files, private readonly AuditLogger $audit) {}

    /** Le service et le niveau demandés sont-ils dans le périmètre de l'utilisateur ? (CDC §6.2) */
    public static function inScope(User $user, string $serviceId, ConfidentialityLevel $level): bool
    {
        return $user->scopes()->where('service_id', $serviceId)
            ->whereHas('level', fn (Builder $q) => $q->where('rank', '>=', $level->rank))->exists();
    }

    /** Document qui porte déjà un fichier de même empreinte SHA-256 (le plus ancien), le cas échéant. */
    public static function duplicateOf(string $sha256, ?string $exceptDocumentId = null): ?Document
    {
        return DocumentVersion::query()->where('sha256', $sha256)
            ->when($exceptDocumentId, fn (Builder $q, string $id) => $q->where('document_id', '!=', $id))
            ->with('document')->oldest()->first()?->document;
    }

    /**
     * @param  array{title: string, service_id: string, folder_id?: string|null, date: string, metadata?: array<string, mixed>, keywords?: list<string>}  $data
     * @param  array<string, scalar|null>  $auditContext
     * @return array{0: Document, 1: DocumentVersion, 2: string|null} document, version initiale, référence du doublon éventuel
     */
    public function create(User $user, DocumentType $type, ConfidentialityLevel $level, array $data, string $path, string $originalName, array $auditContext = []): array
    {
        return DB::transaction(function () use ($user, $type, $level, $data, $path, $originalName, $auditContext) {
            $year = (int) substr($data['date'], 0, 4);
            $document = Document::query()->create([
                'reference' => Document::referenceFor($type->code, $year, (int) DB::scalar("select nextval('document_number_seq')")),
                'title' => trim($data['title']),
                'keywords' => Document::cleanKeywords($data['keywords'] ?? []),
                'document_type_id' => $type->id,
                'service_id' => $data['service_id'],
                'confidentiality_level_id' => $level->id,
                'folder_id' => $data['folder_id'] ?? null,
                'status' => Document::STATUS_QUARANTINE,
                'document_date' => $data['date'],
                'metadata' => collect($type->required_fields)->mapWithKeys(fn (array $f) => [$f['key'] => trim((string) ($data['metadata'][$f['key']] ?? ''))])->all(),
                'owner_id' => $user->id,
            ]);
            $version = $this->files->storeVersion($document, $path, $originalName, 'Version initiale', $user);
            // Doublon (DIG-008) : même empreinte qu'un fichier déjà déposé, signalé sans bloquer
            $duplicate = self::duplicateOf($version->sha256, $document->id)?->reference;
            $this->audit->record('document.create', $document, context: ['fichier' => $version->original_name, 'doublon_de' => $duplicate, ...$auditContext]);

            return [$document, $version, $duplicate];
        });
    }
}
