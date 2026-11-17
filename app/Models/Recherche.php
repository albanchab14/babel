<?php

namespace App\Models;

use Database\Factories\RechercheFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Recherche extends Model
{
    /** @use HasFactory<RechercheFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'recherches';

    protected $fillable = [
        'utilisateur_id',
        'texte',
        'mode',
        'portee',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }
}
