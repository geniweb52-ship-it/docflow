<?php

namespace App\Modules\Archives\Http\Requests;

use App\Modules\Archives\Models\Location;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Création d'un site (sans parent) ou d'un niveau sous un emplacement existant ; le type découle de celui du parent. */
class StoreLocationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'label' => trim((string) $this->input('label')),
            'code' => mb_strtoupper(trim((string) $this->input('code'))),
        ]);
    }

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', Location::class);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'parent_id' => ['nullable', 'uuid', Rule::exists('locations', 'id')->whereNot('type', Location::TYPE_SHELF)],
            'label' => ['required', 'string', 'max:60'],
            'code' => ['required', 'string', 'regex:/^[A-Z0-9-]{1,20}$/', Rule::unique('locations', 'code')],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('parent_id') || $this->childType() !== Location::TYPE_SHELF) {
                    return;
                }
                if ($this->input('capacity') === null) {
                    $validator->errors()->add('capacity', 'Indiquez la capacité en boîtes.');
                }
            },
        ];
    }

    /** Type du niveau à créer, déduit du parent ; sans parent, c'est un site. */
    public function childType(): ?string
    {
        if (! $this->filled('parent_id')) {
            return Location::TYPE_SITE;
        }
        $parentType = Location::query()->whereKey($this->input('parent_id'))->value('type');

        return Location::CHILD_TYPE[$parentType] ?? null;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'parent_id.exists' => 'Impossible de créer un niveau sous cet emplacement.',
            'label.required' => 'Le libellé est obligatoire.',
            'code.required' => 'Code invalide (lettres, chiffres et tirets).',
            'code.regex' => 'Code invalide (lettres, chiffres et tirets).',
            'code.unique' => 'Ce code existe déjà.',
        ];
    }
}
