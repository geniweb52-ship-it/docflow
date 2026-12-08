<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class AcceptInvitationRequest extends FormRequest
{
    /** @return array<string, list<string|ValidationRule|Password>> */
    public function rules(): array
    {
        $rules = [
            'email' => ['required', 'string', 'email', 'max:190'],
            'token' => ['required', 'string', 'max:200'],
        ];

        // Vérification du lien seule (POST /auth/invitation/check) : pas de mot de passe
        if ($this->routeIs('invitation.accept')) {
            $rules['password'] = ['required', 'string', 'max:200', 'confirmed', Password::defaults()];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'password.required' => 'Choisissez un mot de passe.',
            'password.confirmed' => 'Les deux mots de passe ne correspondent pas.',
        ];
    }
}
