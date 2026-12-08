<?php

namespace App\Modules\Documents\Http\Requests;

use App\Modules\Documents\Services\DocumentFiles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/** Nouvelle version d'un document (DIG-005) : fichier et description de la modification. */
class StoreDocumentVersionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['comment' => trim((string) $this->input('comment'))]);
    }

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('document.create');
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $maxKb = (int) ceil((int) config('docflow.uploads.max_size') / 1024);

        return [
            'file' => ['required_without:upload_id', 'nullable', 'file', "max:{$maxKb}"],
            'upload_id' => ['required_without:file', 'nullable', 'uuid'],
            'original_name' => ['nullable', 'string', 'max:255'],
            'comment' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required_without' => 'Fichier manquant.',
            'file.max' => 'Fichier trop volumineux.',
            'upload_id.required_without' => 'Fichier manquant.',
            'comment.required' => 'Décrivez la modification.',
            'comment.min' => 'Décrivez la modification.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $file = $this->file('file');
                $name = $file instanceof UploadedFile ? $file->getClientOriginalName() : (string) $this->input('original_name');
                if ($name !== '' && ($error = DocumentFiles::extensionError($name)) !== null) {
                    $validator->errors()->add('file', $error);
                }
            },
        ];
    }
}
