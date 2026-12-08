<?php

namespace App\Modules\Archives\Http\Requests;

use App\Modules\Archives\Models\Location;
use Illuminate\Foundation\Http\FormRequest;

/** Seuls le libellé et, pour une tablette, la capacité sont modifiables : le code est imprimé sur l'étiquette. */
class UpdateLocationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('label')) {
            $this->merge(['label' => trim((string) $this->input('label'))]);
        }
    }

    public function authorize(): bool
    {
        $location = $this->route('location');

        return $location instanceof Location && (bool) $this->user()?->can('update', $location);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'required', 'string', 'max:60'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['label.required' => 'Le libellé est obligatoire.'];
    }
}
