<?php

namespace App\Models;

use Database\Factories\SignalementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Signalement extends Model
{
    /** @use HasFactory<SignalementFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'signalements';

    protected $fillable = [
        'annotation_id',
        'collection_id',
        'lien_court_id',
        'auteur_id',
        'motif',
        'statut',
        'traite_par_id',
        'traite_le',
    ];

    protected function casts(): array
    {
        return [
            'traite_le' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Annotation, $this> */
    public function annotation(): BelongsTo
    {
        return $this->belongsTo(Annotation::class, 'annotation_id');
    }

    /** @return BelongsTo<Collection, $this> */
    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }

    /** @return BelongsTo<LienCourt, $this> */
    public function lienCourt(): BelongsTo
    {
        return $this->belongsTo(LienCourt::class, 'lien_court_id');
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** @return BelongsTo<User, $this> */
    public function traitePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traite_par_id');
    }
}
