<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\AccessCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'username' => mb_strtolower(trim((string) $this->input('username'))),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'name' => trim((string) $this->input('name')),
        ]);
    }

    /** Contrôle d'accès avant la validation (CDC §6.2) : un compte non autorisé reçoit 403, jamais les règles du formulaire. */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', User::class);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'username' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9._-]{2,39}$/', Rule::unique('users', 'username')],
            'email' => ['required', 'string', 'email:rfc', 'max:150', Rule::unique('users', 'email')],
            'service_id' => ['required', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')->where('active', true)],
            'roles' => ['required', 'array', 'min:1', 'max:4'],
            'roles.*' => ['string', 'distinct', Rule::in(array_keys(AccessCatalog::ROLES))],
            'max_confidentiality' => ['required', 'string', Rule::exists('confidentiality_levels', 'code')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.regex' => '3 à 40 caractères : lettres minuscules, chiffres, point, tiret ou souligné.',
            'username.unique' => 'Cet identifiant est déjà utilisé.',
            'email.unique' => 'Cette adresse est déjà utilisée.',
            'roles.required' => 'Choisissez au moins un rôle.',
        ];
    }
}
