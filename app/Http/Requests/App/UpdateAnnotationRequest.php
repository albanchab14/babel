<?php

namespace App\Http\Requests\App;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAnnotationRequest extends FormRequest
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
            'contenu' => ['sometimes', 'string', 'min:1', 'max:2000'],
            'est_publique' => ['sometimes', 'boolean'],
        ];
    }
}
