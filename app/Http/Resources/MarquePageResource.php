<?php

namespace App\Http\Resources;

use App\Models\MarquePage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MarquePage
 */
class MarquePageResource extends JsonResource
{
    /**
     * @return array{id: string, bibliotheque: string, adresse: string, titre: string|null, a_convertir: bool, cree_le: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->formater(),
            'titre' => $this->titre,
            'a_convertir' => (bool) $this->adresse->a_convertir,
            'cree_le' => $this->created_at->toIso8601String(),
        ];
    }
}
