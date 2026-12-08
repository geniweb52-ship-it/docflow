<?php

namespace App\Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MfaRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'regex:/^\s*(\d\s*){6}$/']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.regex' => 'Le code comporte 6 chiffres.'];
    }
}
