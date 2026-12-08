<?php

namespace App\Support\Models;

use Illuminate\Support\Facades\Auth;

/**
 * Renseigne created_by / updated_by avec l'utilisateur connecté (CDC §5.2, GEN-004).
 */
trait HasAuthors
{
    public static function bootHasAuthors(): void
    {
        static::creating(function ($model) {
            $id = Auth::id();
            $model->created_by ??= $id;
            $model->updated_by ??= $id;
        });
        static::updating(function ($model) {
            $model->updated_by = Auth::id() ?? $model->updated_by;
        });
    }
}
