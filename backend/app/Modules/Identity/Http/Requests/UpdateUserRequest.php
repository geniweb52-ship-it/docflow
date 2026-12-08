<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\AccessCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Liste blanche des champs modifiables (CDC §6.5) ; le motif est exigé par le contrôleur si les droits changent. */
class UpdateUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
        if ($this->has('name')) {
            $this->merge(['name' => trim((string) $this->input('name'))]);
        }
    }

    /** Contrôle d'accès avant la validation (CDC §6.2). */
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target instanceof User && (bool) $this->user()?->can('update', $target);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return [
            'name' => ['sometimes', 'string', 'min:3', 'max:120'],
            'email' => ['sometimes', 'string', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($user->getKey())],
            'service_id' => ['sometimes', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')],
            'roles' => ['sometimes', 'array', 'min:1', 'max:4'],
            'roles.*' => ['string', 'distinct', Rule::in(array_keys(AccessCatalog::ROLES))],
            'max_confidentiality' => ['sometimes', 'string', Rule::exists('confidentiality_levels', 'code')],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['email.unique' => 'Cette adresse est déjà utilisée.'];
    }
}
