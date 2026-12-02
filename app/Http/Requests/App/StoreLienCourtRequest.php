<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLienCourtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', Rule::in(['adresse', 'collection'])],
            'cible.bibliotheque' => ['sometimes', 'nullable', 'string'],
            'cible.adresse' => ['required_if:cible.type,adresse', 'string'],
            'cible.id' => ['required_if:cible.type,collection', 'string'],
            'passage' => ['sometimes', 'nullable', 'string', 'max:3200'],
            'expire_le' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
