<?php

namespace App\Modules\Archives\Http\Requests;

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Création d'une boîte : rangée sur une tablette non pleine, dans un service et un niveau du périmètre de l'auteur. */
class StoreBoxRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'typology' => trim((string) $this->input('typology')),
        ]);
    }

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', Box::class);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'service_id' => ['required', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')->where('active', true)],
            'typology' => ['nullable', 'string', 'max:120'],
            'date_from' => ['required', 'date'],
            'date_to' => ['required', 'date', 'after_or_equal:date_from'],
            'confidentiality' => ['required', 'string', Rule::exists('confidentiality_levels', 'code')],
            'location_id' => ['required', 'uuid', Rule::exists('locations', 'id')->where('type', Location::TYPE_SHELF)],
            'condition' => ['nullable', 'string', 'max:30'],
            'linear_meters' => ['nullable', 'numeric', 'min:0', 'max:9999'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $errors = $validator->errors();
                if (! $errors->has('location_id')) {
                    /** @var Location $shelf */
                    $shelf = Location::query()->findOrFail($this->input('location_id'));
                    if (app(LocationTree::class)->occupied($shelf->id) >= (int) $shelf->capacity) {
                        $errors->add('location_id', 'Cette tablette est pleine.');
                    }
                }
                if (! $errors->has('service_id') && ! $errors->has('confidentiality') && ! $this->withinScope()) {
                    $errors->add('service_id', 'Ce service ou ce niveau de confidentialité est hors de votre périmètre.');
                }
            },
        ];
    }

    private function withinScope(): bool
    {
        /** @var User $user */
        $user = $this->user();
        $rank = ConfidentialityLevel::rankOf((string) $this->input('confidentiality'));

        return $user->scopes()->where('service_id', $this->input('service_id'))
            ->whereHas('level', fn ($q) => $q->where('rank', '>=', $rank))->exists();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'L’intitulé doit comporter au moins 5 caractères.',
            'title.min' => 'L’intitulé doit comporter au moins 5 caractères.',
            'service_id.required' => 'Service inconnu.',
            'service_id.exists' => 'Service inconnu.',
            'date_from.required' => 'Date obligatoire.',
            'date_to.required' => 'Date obligatoire.',
            'date_to.after_or_equal' => 'La date de fin précède la date de début.',
            'location_id.required' => 'Choisissez une tablette.',
            'location_id.exists' => 'Choisissez une tablette.',
        ];
    }
}
