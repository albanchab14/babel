<?php

namespace App\Http\Resources;

use App\Models\Bibliotheque;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Bibliotheque
 */
class BibliothequeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'identifiant' => $this->identifiant,
            'nom' => $this->nom,
            'description' => $this->description ?? '',
            'est_locale' => $this->est_locale,
            'etat' => $this->etat,
            'dernier_contact_le' => $this->dernier_contact_le?->toIso8601String(),
            'cle_changee_le' => $this->cle_changee_le?->toIso8601String(),
            'application_web' => $this->est_locale ? (config('app.frontend_url') ?: null) : null,
        ];
    }
}
