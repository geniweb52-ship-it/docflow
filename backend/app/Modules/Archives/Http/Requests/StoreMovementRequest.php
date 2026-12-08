<?php

namespace App\Modules\Archives\Http\Requests;

use App\Modules\Archives\Models\Movement;
use Illuminate\Foundation\Http\FormRequest;

/** Déplacement d'une boîte vers une tablette désignée par son code (étiquette « LOC-… » acceptée). */
class StoreMovementRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'to_location_code' => preg_replace('/^LOC-/', '', mb_strtoupper(trim((string) $this->input('to_location_code')))),
            'reason' => trim((string) $this->input('reason')),
        ]);
    }

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('movement.create');
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'object_type' => ['required', 'in:box,folder'],
            'object_id' => ['required', 'uuid'],
            'to_location_code' => ['required', 'string', 'max:20'],
            'movement_type' => ['required', 'string', 'in:'.implode(',', array_keys(Movement::TYPES))],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'to_location_code.required' => 'Emplacement inconnu.',
            'movement_type.*' => 'Choisissez le type de mouvement.',
            'reason.required' => 'Indiquez le motif du déplacement.',
            'reason.min' => 'Indiquez le motif du déplacement.',
        ];
    }
}
