<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMoiRequest extends FormRequest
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
            'pseudo' => ['sometimes', 'string', 'min:1', 'max:30'],
            'email' => ['sometimes', 'string', 'email'],
            'mot_de_passe' => ['sometimes', 'string', 'min:8'],
            'mot_de_passe_actuel' => ['sometimes', 'string'],
        ];
    }
}
