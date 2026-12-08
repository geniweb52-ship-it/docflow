<?php

namespace App\Modules\Documents\Http\Requests;

use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Services\DocumentFiles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Dépôt d'un document (DIG-001) : fichier direct ou envoi par morceaux, type documentaire et ses
 * métadonnées obligatoires, service et niveau de confidentialité, dossier physique facultatif.
 */
class StoreDocumentRequest extends FormRequest
{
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
            'title' => ['required', 'string', 'min:3', 'max:250'],
            'document_type_id' => ['required', 'uuid', Rule::exists('document_types', 'id')->where('active', true)],
            'service_id' => ['required', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')->where('active', true)],
            'confidentiality' => ['required', 'string', 'exists:confidentiality_levels,code'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'folder_id' => ['nullable', 'uuid', 'exists:folders,id'],
            'metadata' => ['nullable', 'array'],
            'keywords' => ['nullable', 'array', 'max:20'],
            'keywords.*' => ['string', 'max:60'],
            'metadata.*' => ['nullable', 'string', 'max:250'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required_without' => 'Fichier manquant.',
            'file.max' => 'Fichier trop volumineux.',
            'upload_id.required_without' => 'Fichier manquant.',
            'title.required' => 'Intitulé obligatoire.',
            'title.min' => 'Intitulé obligatoire.',
            'document_type_id.*' => 'Type documentaire obligatoire.',
            'service_id.*' => 'Service obligatoire.',
            'confidentiality.*' => 'Niveau obligatoire.',
            'date.required' => 'Date du document obligatoire.',
            'date.date_format' => 'Date du document invalide.',
            'date.before_or_equal' => 'La date du document ne peut pas être future.',
            'folder_id.*' => 'Dossier introuvable.',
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

                $type = DocumentType::query()->find($this->input('document_type_id'));
                foreach ($type->required_fields ?? [] as $field) {
                    if (trim((string) $this->input("metadata.{$field['key']}")) === '') {
                        $validator->errors()->add("metadata.{$field['key']}", "{$field['label']} : champ obligatoire.");
                    }
                }
            },
        ];
    }
}
