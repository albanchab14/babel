<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSignalementRequest extends FormRequest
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
            'cible.type' => ['required', 'string', Rule::in(['annotation', 'collection', 'lien_court'])],
            'cible.id' => ['required', 'string'],
            'motif' => ['required', 'string', 'min:1', 'max:500'],
        ];
    }
}
