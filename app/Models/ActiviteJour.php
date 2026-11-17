<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActiviteJour extends Model
{
    protected $table = 'activites_jour';

    protected $primaryKey = 'jour';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'jour',
        'pages_lues',
        'recherches',
    ];

    protected function casts(): array
    {
        return [
            'pages_lues' => 'integer',
            'recherches' => 'integer',
        ];
    }
}
