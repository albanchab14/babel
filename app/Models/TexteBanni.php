<?php

namespace App\Models;

use Database\Factories\TexteBanniFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $decide_le
 * @property Carbon $created_at
 */
class TexteBanni extends Model
{
    /** @use HasFactory<TexteBanniFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'textes_bannis';

    protected $fillable = [
        'texte',
        'empreinte',
        'motif',
        'origine_id',
        'statut',
        'decide_le',
    ];

    protected function casts(): array
    {
        return [
            'decide_le' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Bibliotheque, $this> */
    public function origine(): BelongsTo
    {
        return $this->belongsTo(Bibliotheque::class, 'origine_id');
    }

    /** @return HasMany<Adresse, $this> */
    public function adresses(): HasMany
    {
        return $this->hasMany(Adresse::class, 'texte_banni_id');
    }
}
