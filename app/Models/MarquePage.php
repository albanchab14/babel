<?php

namespace App\Models;

use Database\Factories\MarquePageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarquePage extends Model
{
    /** @use HasFactory<MarquePageFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'marque_pages';

    protected $fillable = [
        'utilisateur_id',
        'adresse_id',
        'titre',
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

    /** @return BelongsTo<Adresse, $this> */
    public function adresse(): BelongsTo
    {
        return $this->belongsTo(Adresse::class, 'adresse_id');
    }
}
