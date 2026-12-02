<?php

namespace App\Models;

use Database\Factories\LienCourtFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $expire_le
 * @property Carbon|null $masque_le
 * @property Carbon $created_at
 */
class LienCourt extends Model
{
    /** @use HasFactory<LienCourtFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'liens_courts';

    protected $fillable = [
        'slug',
        'utilisateur_id',
        'collection_id',
        'adresse_id',
        'passage',
        'visites',
        'expire_le',
        'masque_le',
    ];

    protected function casts(): array
    {
        return [
            'visites' => 'integer',
            'expire_le' => 'datetime',
            'masque_le' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class, 'adresse_id');
    }

    /** @return HasMany<Signalement, $this> */
    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class, 'lien_court_id');
    }
}
