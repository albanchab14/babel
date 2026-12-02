<?php

namespace App\Http\Resources;

use App\Models\Signalement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Signalement
 */
class SignalementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if ($this->annotation_id !== null) {
            $cible = ['type' => 'annotation', 'id' => (string) $this->annotation_id];
        } elseif ($this->collection_id !== null) {
            $cible = ['type' => 'collection', 'id' => (string) $this->collection_id];
        } else {
            $cible = ['type' => 'lien_court', 'id' => $this->lienCourt?->slug ?? (string) $this->lien_court_id];
        }

        return [
            'id' => (string) $this->id,
            'cible' => $cible,
            'motif' => $this->motif,
            'statut' => $this->statut,
            'cree_le' => $this->created_at->toIso8601String(),
        ];
    }
}
