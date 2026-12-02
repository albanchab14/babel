<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class DestroyMoiRequest extends FormRequest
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
            'mot_de_passe' => ['required', 'string'],
        ];
    }
}
