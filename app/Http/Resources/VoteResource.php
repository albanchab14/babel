<?php

namespace App\Http\Resources;

use App\Models\Vote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Vote
 */
class VoteResource extends JsonResource
{
    /**
     * @return array{bibliotheque: string, adresse: string, valeur: int, cree_le: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->formater(),
            'valeur' => (int) $this->valeur,
            'cree_le' => $this->created_at->toIso8601String(),
        ];
    }
}
