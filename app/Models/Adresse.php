<?php

namespace App\Models;

use Database\Factories\AdresseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Adresse extends Model
{
    /** @use HasFactory<AdresseFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'adresses';

    protected $fillable = [
        'bibliotheque_id',
        'hexagone',
        'mur',
        'etagere',
        'volume',
        'page',
        'empreinte',
        'empreinte_livre',
        'texte_banni_id',
        'a_convertir',
    ];

    protected function casts(): array
    {
        return [
            'mur' => 'integer',
            'etagere' => 'integer',
            'volume' => 'integer',
            'page' => 'integer',
            'a_convertir' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function formater(): string
    {
        $base = sprintf('%s-w%d-s%d-v%d', $this->hexagone, $this->mur, $this->etagere, $this->volume);

        return $this->page !== null ? sprintf('%s:%d', $base, $this->page) : $base;
    }

    /** @return BelongsTo<Bibliotheque, $this> */
    public function bibliotheque(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class, 'bibliotheque_id');
    }

    /** @return BelongsTo<TexteBanni, $this> */
    public function texteBanni(): BelongsTo
    {
        return $this->belongsTo(TexteBanni::class, 'texte_banni_id');
    }

    /** @return HasMany<MarquePage, $this> */
    public function marquePages(): HasMany
    {
        return $this->hasMany(MarquePage::class, 'adresse_id');
    }

    /** @return HasMany<CollectionPage, $this> */
    public function collectionPages(): HasMany
    {
        return $this->hasMany(CollectionPage::class, 'adresse_id');
    }

    /** @return HasMany<Annotation, $this> */
    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class, 'adresse_id');
    }

    /** @return HasMany<Vote, $this> */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class, 'adresse_id');
    }

    /** @return HasMany<LienCourt, $this> */
    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class, 'adresse_id');
    }
}
