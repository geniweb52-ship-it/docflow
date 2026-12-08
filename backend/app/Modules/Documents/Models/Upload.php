<?php

namespace App\Modules\Documents\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Envoi par morceaux d'un gros fichier : les morceaux sont stockés dans uploads/{id}/ puis assemblés au dépôt.
 *
 * @property string $id
 * @property string $user_id
 * @property string $filename
 * @property int $size
 * @property int $chunks
 */
class Upload extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'filename', 'size', 'chunks'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer', 'chunks' => 'integer'];
    }

    public function directory(): string
    {
        return "uploads/{$this->id}";
    }
}
