<?php

namespace App\Console\Commands;

use App\Services\Babel\ReseauSyncService;
use Babel\Moteur\Moteur;
use Illuminate\Console\Command;

class AnnoncerAnnuaire extends Command
{
    protected $signature = 'babel:annoncer-annuaire';

    protected $description = "S'annonce auprès de l'annuaire du réseau et met à jour la liste des pairs";

    public function handle(Moteur $moteur, ReseauSyncService $sync): int
    {
        $bilan = $sync->annoncerAnnuaire($moteur);

        if ($bilan['ignore']) {
            $this->warn((string) $bilan['message']);

            return self::SUCCESS;
        }

        if (! $bilan['ok']) {
            $this->error((string) $bilan['message']);

            return self::FAILURE;
        }

        foreach ($bilan['avertissements'] as $avertissement) {
            $texte = is_string($avertissement)
                ? $avertissement
                : json_encode($avertissement, JSON_UNESCAPED_UNICODE);

            if (is_string($texte) && $texte !== '') {
                $this->warn($texte);
            }
        }

        $this->info(sprintf(
            "Annonce réussie. %d pair(s) synchronisé(s) depuis l'annuaire (clés changées : %d).",
            $bilan['pairs'],
            $bilan['cles_changees'],
        ));

        return self::SUCCESS;
    }
}
