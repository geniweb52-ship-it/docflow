<?php

namespace App\Modules\Classification\Models;

use App\Modules\Retention\Models\RetentionRule;
use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Type documentaire (DIG-003) : métadonnées obligatoires au dépôt et règle de conservation associée.
 *
 * @property string $id
 * @property string $code
 * @property string $label
 * @property list<array{key: string, label: string, type: string}> $required_fields
 * @property string|null $retention_rule_id
 * @property string|null $classification_node_id
 * @property bool $active
 * @property-read RetentionRule|null $retentionRule
 * @property-read ClassificationNode|null $classificationNode
 */
class DocumentType extends Model
{
    use HasAuthors, HasUuids;

    protected $fillable = ['code', 'label', 'required_fields', 'retention_rule_id', 'classification_node_id', 'active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['required_fields' => 'array', 'active' => 'boolean'];
    }

    /** @return BelongsTo<RetentionRule, $this> */
    public function retentionRule(): BelongsTo
    {
        return $this->belongsTo(RetentionRule::class);
    }

    /** @return BelongsTo<ClassificationNode, $this> */
    public function classificationNode(): BelongsTo
    {
        return $this->belongsTo(ClassificationNode::class);
    }
}
