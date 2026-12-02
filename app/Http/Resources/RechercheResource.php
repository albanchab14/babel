<?php

namespace App\Http\Resources;

use App\Models\Recherche;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Recherche
 */
class RechercheResource extends JsonResource
{
    /**
     * @return array{id: string, texte: string, mode: string, portee: string, cree_le: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'texte' => $this->texte,
            'mode' => $this->mode,
            'portee' => $this->portee,
            'cree_le' => $this->created_at->toIso8601String(),
        ];
    }
}
