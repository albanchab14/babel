<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class ReordonnerPagesCollectionRequest extends FormRequest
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
            'pages' => ['present', 'array'],
            'pages.*.bibliotheque' => ['sometimes', 'nullable', 'string'],
            'pages.*.adresse' => ['required', 'string'],
        ];
    }
}
