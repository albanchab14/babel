<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UtilisateurResource extends JsonResource
{
    /**
     * @return array{id: string, pseudo: string, email: string, role: string, cree_le: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'pseudo' => $this->pseudo,
            'email' => $this->email,
            'role' => $this->role->value,
            'cree_le' => $this->created_at->toIso8601String(),
        ];
    }
}
