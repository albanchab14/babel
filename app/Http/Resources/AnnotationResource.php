<?php

namespace App\Http\Resources;

use App\Models\Annotation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Annotation
 */
class AnnotationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pageBannie = $this->adresse->texteBanni?->statut === 'applique';
        $userId = $request->user()?->id;

        return [
            'id' => (string) $this->id,
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->formater(),
            'contenu' => $this->contenu,
            'est_publique' => (bool) $this->est_publique,
            'masquee' => $this->masque_le !== null || $pageBannie,
            'a_convertir' => (bool) $this->adresse->a_convertir,
            'auteur' => [
                'pseudo' => $this->utilisateur->pseudo,
            ],
            'est_a_moi' => $userId !== null && $this->utilisateur_id === $userId,
            'cree_le' => $this->created_at->toIso8601String(),
            'maj_le' => $this->updated_at->toIso8601String(),
        ];
    }
}
