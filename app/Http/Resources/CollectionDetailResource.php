<?php

namespace App\Http\Resources;

use App\Models\Collection;
use App\Models\CollectionPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Collection
 */
class CollectionDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pages = $this->pages->map(fn (CollectionPage $p): array => [
            'position' => (int) $p->position,
            'bibliotheque' => $p->adresse->bibliotheque->identifiant,
            'adresse' => $p->adresse->formater(),
            'masquee' => $p->adresse->texteBanni?->statut === 'applique',
            'a_convertir' => (bool) $p->adresse->a_convertir,
        ])->values();

        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'description' => $this->description ?? '',
            'est_publique' => (bool) $this->est_publique,
            'masquee' => $this->masque_le !== null,
            'nombre_pages' => $pages->count(),
            'cree_le' => $this->created_at->toIso8601String(),
            'maj_le' => $this->updated_at->toIso8601String(),
            'pages' => $pages,
        ];
    }
}
