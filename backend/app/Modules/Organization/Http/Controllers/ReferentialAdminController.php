<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditActions;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Classification\Models\ClassificationNode;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Modules\Retention\Http\Controllers\RetentionController;
use App\Modules\Retention\Models\RetentionRule;
use App\Support\Http\Problem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Administration des référentiels (CDC §4.2, §4.13, GEN-005) : services, types documentaires, plan de classement
 * et règles de conservation. Réservée à admin.access. Les codes ne changent jamais (ils entrent dans les références) ;
 * rien n'est supprimé : un élément désactivé n'est plus proposé à la saisie. Chaque changement est journalisé
 * avec ses valeurs avant / après, ce qui constitue l'historique consultable de chaque élément.
 */
class ReferentialAdminController extends Controller
{
    /** Libellés des champs dans l'historique. */
    private const FIELD_LABELS = [
        'name' => 'nom', 'direction' => 'direction', 'label' => 'libellé', 'active' => 'actif',
        'required_fields' => 'métadonnées obligatoires', 'retention_rule_id' => 'règle de conservation',
        'category' => 'catégorie', 'duration_months' => 'durée', 'trigger_event' => 'point de départ',
        'final_disposition' => 'sort final', 'approved_by' => 'approuvée par', 'approved_at' => 'approuvée le',
    ];

    /** Segment d'URL de l'historique → type d'objet du journal d'audit. */
    private const HISTORY_TYPES = [
        'services' => 'service', 'document-types' => 'document_type',
        'classification' => 'classification_node', 'retention-rules' => 'retention_rule',
    ];

    private const DISPOSITIONS = [RetentionRule::DISPOSITION_ELIMINATION, RetentionRule::DISPOSITION_CONSERVATION, RetentionRule::DISPOSITION_REVIEW];

    public function __construct(private readonly AuditLogger $audit) {}

    public function storeService(Request $request): JsonResponse
    {
        $this->authorize('create', User::class);
        $request->merge([
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
            'name' => trim((string) $request->input('name')),
            'direction' => trim((string) $request->input('direction')),
        ]);
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z]{2,6}$/', Rule::unique('services', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'direction' => ['required', 'string', 'max:120'],
        ], [
            'code.regex' => '2 à 6 lettres majuscules.',
            'code.unique' => 'Ce code existe déjà.',
            'name.required' => 'Nom obligatoire.',
            'direction.required' => 'Direction obligatoire.',
        ]);

        $service = DB::transaction(function () use ($data) {
            $service = Service::query()->create($data);
            $this->audit->record('service.create', $service);

            return $service;
        });

        return response()->json(['data' => ReferentialController::service($service)], 201);
    }

    public function updateService(Request $request, Service $service): JsonResponse
    {
        $this->authorize('create', User::class);
        $this->trimInputs($request, ['name', 'direction']);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'direction' => ['sometimes', 'required', 'string', 'max:120'],
            'active' => ['sometimes', 'boolean'],
        ], ['name.required' => 'Nom obligatoire.', 'direction.required' => 'Direction obligatoire.']);

        if (($data['active'] ?? true) === false && $service->active) {
            $users = $service->users()->where('status', '!=', User::STATUS_SUSPENDED)->count();
            if ($users > 0) {
                return Problem::invalid(['active' => ["{$users} compte(s) non suspendu(s) sont rattachés à ce service : changez-les de service d’abord."]]);
            }
        }

        $this->applyChanges($service, $data, 'service.update');

        return response()->json(['data' => ReferentialController::service($service)]);
    }

    public function storeDocumentType(Request $request): JsonResponse
    {
        $this->authorize('create', User::class);
        $request->merge([
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
            'label' => trim((string) $request->input('label')),
        ]);
        $data = $request->validate([
            'code' => ['required', 'regex:/^[A-Z]{2,5}$/', Rule::unique('document_types', 'code')],
            'label' => ['required', 'string', 'max:80'],
            ...$this->documentTypeRules(),
        ], [
            'code.regex' => '2 à 5 lettres majuscules.',
            'code.unique' => 'Ce code existe déjà.',
            ...$this->documentTypeMessages(),
        ]);

        $type = DB::transaction(function () use ($data) {
            $rule = RetentionRule::query()->where('category', $data['retention_rule'])->firstOrFail();
            $type = DocumentType::query()->create([
                'code' => $data['code'],
                'label' => $data['label'],
                'retention_rule_id' => $rule->id,
                'required_fields' => $this->normalizeFields($data['required_fields']),
            ]);
            $this->audit->record('document_type.create', $type, context: ['regle' => $rule->category]);

            return $type;
        });

        return response()->json(['data' => ReferentialController::documentType($type->load('retentionRule'))], 201);
    }

    public function updateDocumentType(Request $request, DocumentType $documentType): JsonResponse
    {
        $this->authorize('create', User::class);
        $this->trimInputs($request, ['label']);
        $rules = $this->documentTypeRules();
        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:80'],
            'retention_rule' => ['sometimes', ...$rules['retention_rule']],
            'required_fields' => ['sometimes', ...$rules['required_fields']],
            'required_fields.*.key' => $rules['required_fields.*.key'],
            'required_fields.*.label' => $rules['required_fields.*.label'],
            'required_fields.*.type' => $rules['required_fields.*.type'],
            'active' => ['sometimes', 'boolean'],
        ], $this->documentTypeMessages());

        if (isset($data['retention_rule'])) {
            $data['retention_rule_id'] = RetentionRule::query()->where('category', $data['retention_rule'])->value('id');
            unset($data['retention_rule']);
        }
        if (isset($data['required_fields'])) {
            $data['required_fields'] = $this->normalizeFields($data['required_fields']);
        }

        $this->applyChanges($documentType, $data, 'document_type.update');

        return response()->json(['data' => ReferentialController::documentType($documentType->load('retentionRule'))]);
    }

    public function storeClassification(Request $request): JsonResponse
    {
        $this->authorize('create', User::class);
        $request->merge([
            'code' => trim((string) $request->input('code')),
            'label' => trim((string) $request->input('label')),
            'parent_id' => $request->input('parent_id') ?: null,
        ]);
        $data = $request->validate([
            'parent_id' => ['nullable', 'uuid', Rule::exists('classification_nodes', 'id')->where('active', true)],
            'code' => ['required', 'string', 'max:20', 'regex:/^\d+(\.\d+)*$/', Rule::unique('classification_nodes', 'code')],
            'label' => ['required', 'string', 'max:120'],
        ], [
            'parent_id.exists' => 'Rubrique parente inconnue ou désactivée.',
            'code.required' => 'Code obligatoire.',
            'code.regex' => 'Chiffres séparés par des points (ex. 3.2.1).',
            'code.unique' => 'Ce code existe déjà.',
            'label.required' => 'Libellé obligatoire.',
        ]);

        // Le code d'une sous-rubrique prolonge celui de sa parente (3.2 → 3.2.1) ; une racine n'a qu'un segment.
        $parent = $data['parent_id'] !== null ? ClassificationNode::query()->findOrFail($data['parent_id']) : null;
        $expected = $parent !== null ? '/^'.preg_quote($parent->code, '/').'\.\d+$/' : '/^\d+$/';
        if (! preg_match($expected, $data['code'])) {
            return Problem::invalid(['code' => [$parent !== null ? "Le code doit être de la forme {$parent->code}.n." : 'Une rubrique racine a un code d’un seul nombre.']]);
        }

        $node = DB::transaction(function () use ($data, $parent) {
            $node = ClassificationNode::query()->create([
                'parent_id' => $parent?->id,
                'code' => $data['code'],
                'label' => $data['label'],
                'version' => 1,
            ]);
            $this->audit->record('classification.create', $node, context: ['parent' => $parent?->code]);

            return $node;
        });

        return response()->json(['data' => ReferentialController::classificationNode($node->refresh())], 201);
    }

    /** Renomme ou (dés)active une rubrique ; chaque modification incrémente sa version (historique du plan, §4.2). */
    public function updateClassification(Request $request, ClassificationNode $node): JsonResponse
    {
        $this->authorize('create', User::class);
        $this->trimInputs($request, ['label']);
        $data = $request->validate([
            'label' => ['sometimes', 'required', 'string', 'max:120'],
            'active' => ['sometimes', 'boolean'],
        ], ['label.required' => 'Libellé obligatoire.']);

        if (($data['active'] ?? true) === false && ClassificationNode::query()->where('parent_id', $node->id)->where('active', true)->exists()) {
            return Problem::invalid(['active' => ['Désactivez d’abord les sous-rubriques actives.']]);
        }
        if (($data['active'] ?? false) === true && $node->parent_id !== null && ! ClassificationNode::query()->whereKey($node->parent_id)->where('active', true)->exists()) {
            return Problem::invalid(['active' => ['Réactivez d’abord la rubrique parente.']]);
        }

        $this->applyChanges($node, $data, 'classification.update', bumpVersion: true);

        return response()->json(['data' => ReferentialController::classificationNode($node)]);
    }

    /** Nouvelle règle du tableau de gestion, saisie d'après la décision écrite de l'autorité de DCS (§7, G-07). */
    public function storeRetentionRule(Request $request): JsonResponse
    {
        $this->authorize('create', User::class);
        $this->trimInputs($request, ['category', 'trigger_event', 'approved_by']);
        $data = $request->validate([
            'category' => ['required', 'string', 'max:120', Rule::unique('retention_rules', 'category')],
            ...$this->retentionRules(),
        ], $this->retentionMessages());

        $rule = DB::transaction(function () use ($data) {
            $rule = RetentionRule::query()->create($this->retentionAttributes($data));
            $this->audit->record('retention_rule.create', $rule, objectReference: $rule->category, context: ['duree' => $rule->duration_months.' mois', 'sort_final' => $rule->final_disposition]);

            return $rule;
        });

        return response()->json(['data' => RetentionController::rule($rule)], 201);
    }

    /**
     * Modifie une règle : une nouvelle approbation et un motif sont exigés. Les échéances sont recalculées
     * avec la nouvelle durée ; les propositions d'élimination déjà ouvertes gardent leurs échéances.
     */
    public function updateRetentionRule(Request $request, RetentionRule $rule): JsonResponse
    {
        $this->authorize('create', User::class);
        $this->trimInputs($request, ['category', 'trigger_event', 'approved_by', 'reason']);
        $data = $request->validate([
            'category' => ['required', 'string', 'max:120', Rule::unique('retention_rules', 'category')->ignore($rule->id)],
            ...$this->retentionRules(),
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [...$this->retentionMessages(), 'reason.*' => 'Indiquez le motif de la modification (5 caractères minimum).']);

        $this->applyChanges($rule, $this->retentionAttributes($data), 'retention_rule.update', reason: $data['reason'], reference: $data['category']);

        return response()->json(['data' => RetentionController::rule($rule)]);
    }

    /** Historique d'un élément de référentiel, tiré du journal d'audit (append-only, chaîné). */
    public function history(Request $request, string $type, string $id): JsonResponse
    {
        $this->authorize('create', User::class);
        abort_unless(isset(self::HISTORY_TYPES[$type]) && preg_match('/^[0-9a-f-]{36}$/', $id), 404);

        $events = AuditEvent::query()
            ->where('object_type', self::HISTORY_TYPES[$type])
            ->where('object_id', $id)
            ->orderByDesc('seq')->limit(100)->get()
            ->map(fn (AuditEvent $e) => [
                'id' => $e->id,
                'occurred_at' => $e->occurred_at->utc()->toIso8601ZuluString(),
                'actor' => $e->actor_label,
                'action' => AuditActions::label($e->action),
                'changes' => $e->context,
            ]);

        return response()->json(['data' => $events->values()]);
    }

    /**
     * Enregistre les champs modifiés et les journalise (« ancien → nouveau ») dans la même transaction.
     * Sans changement réel, rien n'est écrit.
     *
     * @param  array<string, mixed>  $data
     */
    private function applyChanges(Model $model, array $data, string $action, bool $bumpVersion = false, ?string $reason = null, ?string $reference = null): void
    {
        $model->fill($data);
        $dirty = $model->getDirty();
        if ($dirty === []) {
            return;
        }

        $changes = [];
        foreach (array_keys($dirty) as $field) {
            $label = self::FIELD_LABELS[$field] ?? $field;
            $changes[$label] = $this->display($field, $model->getOriginal($field)).' → '.$this->display($field, $model->getAttribute($field));
        }
        if ($reason !== null) {
            $changes['motif'] = $reason;
        }

        DB::transaction(function () use ($model, $action, $bumpVersion, $changes, $reference) {
            if ($bumpVersion) {
                $model->setAttribute('version', (int) $model->getAttribute('version') + 1);
            }
            $model->save();
            $this->audit->record($action, $model, context: $changes, objectReference: $reference);
        });
    }

    private function display(string $field, mixed $value): string
    {
        return match (true) {
            $value === null => '—',
            is_bool($value) => $value ? 'oui' : 'non',
            $field === 'retention_rule_id' => (string) (RetentionRule::query()->whereKey($value)->value('category') ?? '—'),
            $field === 'duration_months' => intdiv((int) $value, 12).' ans',
            $field === 'required_fields' => implode(', ', array_column(is_array($value) ? $value : (array) json_decode((string) $value, true), 'label')) ?: 'aucune',
            $value instanceof Carbon => $value->format('d/m/Y'),
            default => (string) $value,
        };
    }

    /** @param  list<string>  $fields */
    private function trimInputs(Request $request, array $fields): void
    {
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $request->merge([$field => trim((string) $request->input($field))]);
            }
        }
    }

    /** @return array<string, list<mixed>> */
    private function documentTypeRules(): array
    {
        return [
            'retention_rule' => ['required', 'string', Rule::exists('retention_rules', 'category')],
            'required_fields' => ['present', 'array', 'max:15'],
            'required_fields.*.key' => ['required', 'string', 'regex:/^[a-z0-9_]{1,40}$/', 'distinct'],
            'required_fields.*.label' => ['required', 'string', 'min:2', 'max:80'],
            'required_fields.*.type' => ['required', Rule::in(['text', 'date', 'number'])],
        ];
    }

    /** @return array<string, string> */
    private function documentTypeMessages(): array
    {
        return [
            'label.required' => 'Libellé obligatoire.',
            'retention_rule.required' => 'Règle de conservation obligatoire.',
            'retention_rule.exists' => 'Règle de conservation obligatoire.',
            'required_fields.*.key.distinct' => 'Deux champs portent le même nom.',
        ];
    }

    /**
     * @param  array<int, array{key: string, label: string, type: string}>  $fields
     * @return list<array{key: string, label: string, type: string}>
     */
    private function normalizeFields(array $fields): array
    {
        return array_map(fn (array $f) => ['key' => $f['key'], 'label' => trim($f['label']), 'type' => $f['type']], array_values($fields));
    }

    /** @return array<string, list<mixed>> */
    private function retentionRules(): array
    {
        return [
            'duration_years' => ['required', 'integer', 'min:1', 'max:100'],
            'trigger_event' => ['required', 'string', 'max:120'],
            'final_disposition' => ['required', Rule::in(self::DISPOSITIONS)],
            'approved_by' => ['required', 'string', 'max:120'],
            'approved_at' => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    /** @return array<string, string> */
    private function retentionMessages(): array
    {
        return [
            'category.required' => 'Catégorie obligatoire.',
            'category.unique' => 'Cette catégorie existe déjà.',
            'duration_years.*' => 'Durée en années, de 1 à 100.',
            'trigger_event.required' => 'Point de départ obligatoire.',
            'final_disposition.*' => 'Sort final obligatoire.',
            'approved_by.required' => 'Autorité d’approbation obligatoire.',
            'approved_at.required' => 'Date d’approbation obligatoire.',
            'approved_at.before_or_equal' => 'La date d’approbation ne peut pas être dans le futur.',
            'approved_at.date' => 'Date invalide.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{category: string, duration_months: int, trigger_event: string, final_disposition: string, approved_by: string, approved_at: Carbon}
     */
    private function retentionAttributes(array $data): array
    {
        return [
            'category' => (string) $data['category'],
            'duration_months' => (int) $data['duration_years'] * 12,
            'trigger_event' => (string) $data['trigger_event'],
            'final_disposition' => (string) $data['final_disposition'],
            'approved_by' => (string) $data['approved_by'],
            'approved_at' => Carbon::parse((string) $data['approved_at'])->startOfDay(),
        ];
    }
}
