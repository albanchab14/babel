<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class AjouterPageCollectionRequest extends FormRequest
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
            'bibliotheque' => ['sometimes', 'nullable', 'string'],
            'adresse' => ['required', 'string'],
            'position' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
