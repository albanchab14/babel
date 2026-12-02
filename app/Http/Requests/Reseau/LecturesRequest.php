<?php

namespace App\Http\Requests\Reseau;

use Illuminate\Foundation\Http\FormRequest;

class LecturesRequest extends FormRequest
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
            'adresses' => ['required', 'array', 'min:1', 'max:50'],
        ];
    }
}
