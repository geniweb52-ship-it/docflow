<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UserActionRequest extends FormRequest
{
    /** Contrôle d'accès avant la validation (CDC §6.2). */
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target instanceof User && (bool) $this->user()?->can('update', $target);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:500']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Un motif est obligatoire.',
            'reason.min' => 'Le motif doit comporter au moins 5 caractères.',
        ];
    }
}
