<?php

namespace App\Http\Requests\Reseau;

use Illuminate\Foundation\Http\FormRequest;

class PagesPopulairesRequest extends FormRequest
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
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function taille(): int
    {
        return (int) ($this->validated('taille') ?? 20);
    }
}
