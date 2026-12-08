<?php

namespace App\Modules\Classification\Models;

use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Rubrique du plan de classement (DIG-002), arborescente par parent_id.
 *
 * @property string $id
 * @property string|null $parent_id
 * @property string $code
 * @property string $label
 * @property int $version
 * @property bool $active
 */
class ClassificationNode extends Model
{
    use HasAuthors, HasUuids;

    protected $fillable = ['parent_id', 'code', 'label', 'version', 'active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['version' => 'integer', 'active' => 'boolean'];
    }
}
