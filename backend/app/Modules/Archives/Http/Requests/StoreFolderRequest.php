<?php

namespace App\Modules\Archives\Http\Requests;

use App\Modules\Archives\Models\Box;
use Illuminate\Foundation\Http\FormRequest;

/** Ajout d'un dossier dans une boîte visible par l'auteur. */
class StoreFolderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'dates_label' => trim((string) $this->input('dates_label')),
        ]);
    }

    public function authorize(): bool
    {
        $box = $this->route('box');

        return $box instanceof Box && (bool) $this->user()?->can('update', $box);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'dates_label' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['title.required' => 'Intitulé obligatoire.', 'title.min' => 'Intitulé obligatoire.'];
    }
}
