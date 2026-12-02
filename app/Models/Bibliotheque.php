<?php

namespace App\Models;

use Database\Factories\BibliothequeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $dernier_contact_le
 * @property Carbon|null $vue_annuaire_le
 * @property Carbon|null $cle_changee_le
 */
class Bibliotheque extends Model
{
    /** @use HasFactory<BibliothequeFactory> */
    use HasFactory;

    protected $table = 'bibliotheques';

    protected $fillable = [
        'identifiant',
        'nom',
        'description',
        'url_actuelle',
        'est_locale',
        'etat',
        'echecs_consecutifs',
        'dernier_contact_le',
        'vue_annuaire_le',
        'empreinte_cle',
        'cle_changee_le',
    ];

    protected function casts(): array
    {
        return [
            'est_locale' => 'boolean',
            'echecs_consecutifs' => 'integer',
            'dernier_contact_le' => 'datetime',
            'vue_annuaire_le' => 'datetime',
            'cle_changee_le' => 'datetime',
        ];
    }

    /** @return HasMany<Adresse, $this> */
    public function adresses(): HasMany
    {
        return $this->hasMany(Adresse::class, 'bibliotheque_id');
    }

    /** @return HasMany<TexteBanni, $this> */
    public function textesBannis(): HasMany
    {
        return $this->hasMany(TexteBanni::class, 'origine_id');
    }
}
