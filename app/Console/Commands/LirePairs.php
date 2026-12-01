<?php

namespace App\Console\Commands;

use App\Services\Babel\ReseauSyncService;
use Babel\Moteur\Moteur;
use Illuminate\Console\Command;

class LirePairs extends Command
{
    protected $signature = 'babel:lire-pairs';

    protected $description = "Récupère la liste des pairs depuis l'annuaire du réseau";

    public function handle(Moteur $moteur, ReseauSyncService $sync): int
    {
        $bilan = $sync->lirePairsAnnuaire($moteur);

        if ($bilan['ignore']) {
            $this->warn((string) $bilan['message']);

            return self::SUCCESS;
        }

        if (! $bilan['ok']) {
            $this->error((string) $bilan['message']);

            return self::FAILURE;
        }

        $this->info(sprintf(
            "Lecture des pairs réussie : %d pair(s) synchronisé(s) (clés changées : %d).",
            $bilan['pairs'],
            $bilan['cles_changees'],
        ));

        return self::SUCCESS;
    }
}
