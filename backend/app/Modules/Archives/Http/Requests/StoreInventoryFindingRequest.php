<?php

namespace App\Modules\Archives\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Scan d'une boîte pendant un inventaire, avec la tablette en cours (étiquette « LOC-… » acceptée). */
class StoreInventoryFindingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $shelf = preg_replace('/^LOC-/', '', mb_strtoupper(trim((string) $this->input('location_code'))));
        $this->merge([
            'code' => mb_strtoupper(trim((string) $this->input('code'))),
            'location_code' => $shelf !== '' ? $shelf : null,
        ]);
    }

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('inventory.manage');
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:40'],
            'location_code' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.required' => 'Code obligatoire.'];
    }
}
