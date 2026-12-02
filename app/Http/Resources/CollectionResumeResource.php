<?php

namespace App\Http\Resources;

use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Collection
 */
class CollectionResumeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'description' => $this->description ?? '',
            'est_publique' => (bool) $this->est_publique,
            'masquee' => $this->masque_le !== null,
            'nombre_pages' => (int) ($this->pages_count ?? $this->pages()->count()),
            'cree_le' => $this->created_at->toIso8601String(),
            'maj_le' => $this->updated_at->toIso8601String(),
        ];
    }
}
