<?php

namespace App\Http\Requests\App;

use App\Http\Requests\PaginationRequest;

class IndexMarquePageRequest extends PaginationRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'bibliotheque' => ['sometimes', 'string'],
            'livre' => ['sometimes', 'string'],
        ];
    }
}
