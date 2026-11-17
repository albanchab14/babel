<?php

namespace App\Services\Babel;

use App\Models\ActiviteJour;
use Illuminate\Support\Facades\DB;

class ActiviteService
{
    public function enregistrerPageLue(): void
    {
        $this->incrementer('pages_lues');
    }

    public function enregistrerRecherche(): void
    {
        $this->incrementer('recherches');
    }

    private function incrementer(string $colonne): void
    {
        $jour = now()->toDateString();

        DB::transaction(function () use ($jour, $colonne): void {
            ActiviteJour::firstOrCreate(
                ['jour' => $jour],
                ['pages_lues' => 0, 'recherches' => 0],
            );

            ActiviteJour::where('jour', $jour)->increment($colonne);
        });
    }
}
