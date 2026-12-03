<?php

namespace App\Models;

use App\Enums\RoleUtilisateur;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property RoleUtilisateur $role
 */
#[Fillable(['pseudo', 'email', 'password', 'role', 'suspendu_le', 'derniere_connexion_le'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'role' => RoleUtilisateur::class,
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'suspendu_le' => 'datetime',
            'derniere_connexion_le' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === RoleUtilisateur::Admin;
    }

    public function estSuspendu(): bool
    {
        return $this->suspendu_le !== null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() && ! $this->estSuspendu();
    }

    public function getFilamentName(): string
    {
        return $this->pseudo;
    }

    /** @return HasMany<MarquePage, $this> */
    public function marquePages(): HasMany
    {
        return $this->hasMany(MarquePage::class, 'utilisateur_id');
    }

    /** @return HasMany<Collection, $this> */
    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class, 'utilisateur_id');
    }

    /** @return HasMany<Annotation, $this> */
    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class, 'utilisateur_id');
    }

    /** @return HasMany<Vote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'utilisateur_id');
    }

    /** @return HasMany<LienCourt, $this> */
    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class, 'utilisateur_id');
    }

    /** @return HasMany<Recherche, $this> */
    public function recherches(): HasMany
    {
        return $this->hasMany(Recherche::class, 'utilisateur_id');
    }

    /** @return HasMany<Signalement, $this> */
    public function signalementsAuteur(): HasMany
    {
        return $this->hasMany(Signalement::class, 'auteur_id');
    }

    /** @return HasMany<Signalement, $this> */
    public function signalementsTraites(): HasMany
    {
        return $this->hasMany(Signalement::class, 'traite_par_id');
    }
}
