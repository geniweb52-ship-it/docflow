<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Mot de passe : 12 caractères minimum et absent des listes de mots de passe compromis (CDC §6.1). */
class ChangePasswordRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'current' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'max:200', 'different:current', Password::defaults()],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'current.current_password' => 'Mot de passe actuel incorrect.',
            'password.different' => 'Le nouveau mot de passe doit être différent de l’actuel.',
        ];
    }
}
