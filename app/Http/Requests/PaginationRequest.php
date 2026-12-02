<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PaginationRequest extends FormRequest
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
            'lot' => ['sometimes', 'integer', 'min:1'],
            'taille' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    public function lot(): int
    {
        return (int) ($this->validated('lot') ?? 1);
    }

    public function taille(): int
    {
        return (int) ($this->validated('taille') ?? 20);
    }
}
