<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class InscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'pseudo' => ['required', 'string', 'min:1', 'max:30'],
            'email' => ['required', 'string', 'email'],
            'mot_de_passe' => ['required', 'string', 'min:8'],
        ];
    }
}
