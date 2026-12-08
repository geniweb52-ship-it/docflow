<?php

namespace App\Modules\Archives\Http\Requests;

use App\Modules\Archives\Models\Loan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

/** Demande de prêt d'une boîte ou d'un dossier (l'un ou l'autre). */
class StoreLoanRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['reason' => trim((string) $this->input('reason'))]);
    }

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('loan.request');
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $today = Carbon::today()->toDateString();
        $max = Carbon::today()->addDays(Loan::MAX_DAYS)->toDateString();

        return [
            'box_id' => ['required_without:folder_id', 'nullable', 'uuid'],
            'folder_id' => ['required_without:box_id', 'nullable', 'uuid'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'due_at' => ['required', 'date', "after:{$today}", "before_or_equal:{$max}"],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Le motif doit comporter au moins 5 caractères.',
            'reason.min' => 'Le motif doit comporter au moins 5 caractères.',
            'due_at.required' => 'Date obligatoire.',
            'due_at.after' => 'La date de retour doit être postérieure à aujourd’hui.',
            'due_at.before_or_equal' => 'La durée d’un prêt est limitée à '.Loan::MAX_DAYS.' jours.',
        ];
    }
}
