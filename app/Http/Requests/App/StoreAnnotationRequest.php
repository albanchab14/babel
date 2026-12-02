<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class StoreAnnotationRequest extends FormRequest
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
            'contenu' => ['required', 'string', 'min:1', 'max:2000'],
            'est_publique' => ['required', 'boolean'],
        ];
    }
}
