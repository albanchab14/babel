<?php

namespace App\Http\Resources;

use App\Models\LienCourt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LienCourt
 */
class LienCourtResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->adresse_id !== null) {
            $adr = $this->adresse;
            $cible = [
                'type' => 'adresse',
                'bibliotheque' => $adr->bibliotheque->identifiant,
                'adresse' => $adr->formater(),
                'niveau' => $adr->page !== null ? 'page' : 'livre',
            ];
        } else {
            $cible = [
                'type' => 'collection',
                'id' => (string) $this->collection_id,
            ];
        }

        return [
            'slug' => $this->slug,
            'cible' => $cible,
            'passage' => $this->passage,
            'visites' => (int) $this->visites,
            'expire_le' => $this->expire_le?->toIso8601String(),
            'cree_le' => $this->created_at->toIso8601String(),
        ];
    }
}
