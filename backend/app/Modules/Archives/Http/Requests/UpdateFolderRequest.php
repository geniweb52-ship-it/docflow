<?php

namespace App\Modules\Archives\Http\Requests;

use App\Modules\Archives\Models\Folder;
use Illuminate\Foundation\Http\FormRequest;

/** Modification de l'intitulé ou des dates d'un dossier, par qui peut modifier sa boîte. */
class UpdateFolderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(array_map(fn ($v) => trim((string) $v), $this->only(['title', 'dates_label'])));
    }

    public function authorize(): bool
    {
        $folder = $this->route('folder');

        return $folder instanceof Folder && (bool) $this->user()?->can('update', $folder->box);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:200'],
            'dates_label' => ['sometimes', 'required', 'string', 'max:40'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Intitulé obligatoire.',
            'title.min' => 'Intitulé obligatoire.',
            'dates_label.required' => 'Dates obligatoires.',
        ];
    }
}
