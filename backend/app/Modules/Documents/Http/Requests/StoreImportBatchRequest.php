<?php

namespace App\Modules\Documents\Http\Requests;

use App\Modules\Classification\Models\DocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Ouverture d'un lot d'import (DIG-008) : paramètres communs du dépôt (comme un dépôt unitaire, sans
 * fichier ni intitulé) et liste des fichiers attendus, chacun avec son nom, sa taille et son intitulé.
 */
class StoreImportBatchRequest extends FormRequest
{
    public const MAX_FILES = 500;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('document.create');
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'min:3', 'max:200'],
            'document_type_id' => ['required', 'uuid', Rule::exists('document_types', 'id')->where('active', true)],
            'service_id' => ['required', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')->where('active', true)],
            'confidentiality' => ['required', 'string', 'exists:confidentiality_levels,code'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'folder_id' => ['nullable', 'uuid', 'exists:folders,id'],
            'metadata' => ['nullable', 'array'],
            'metadata.*' => ['nullable', 'string', 'max:250'],
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES],
            'files.*.name' => ['required', 'string', 'max:255'],
            'files.*.size' => ['required', 'integer', 'min:1', 'max:'.(int) config('docflow.uploads.max_size')],
            'files.*.title' => ['required', 'string', 'min:3', 'max:250'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'label.*' => 'Libellé du lot obligatoire (3 caractères minimum).',
            'document_type_id.*' => 'Type documentaire obligatoire.',
            'service_id.*' => 'Service obligatoire.',
            'confidentiality.*' => 'Niveau obligatoire.',
            'date.required' => 'Date du document obligatoire.',
            'date.date_format' => 'Date du document invalide.',
            'date.before_or_equal' => 'La date du document ne peut pas être future.',
            'folder_id.*' => 'Dossier introuvable.',
            'files.required' => 'Ajoutez au moins un fichier.',
            'files.min' => 'Ajoutez au moins un fichier.',
            'files.max' => 'Un lot compte au plus '.self::MAX_FILES.' fichiers.',
            'files.*.name.*' => 'Nom de fichier invalide.',
            'files.*.size.max' => 'Fichier trop volumineux.',
            'files.*.size.*' => 'Fichier vide ou taille invalide.',
            'files.*.title.*' => 'Intitulé obligatoire (3 caractères minimum).',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $seen = [];
                foreach ((array) $this->input('files') as $i => $file) {
                    $key = ($file['name'] ?? '').'|'.($file['size'] ?? '');
                    if (isset($seen[$key])) {
                        $validator->errors()->add("files.{$i}.name", 'Ce fichier figure déjà dans le lot.');
                    }
                    $seen[$key] = true;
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
