<?php

namespace App\Console\Commands;

use App\Services\Babel\ReseauSyncService;
use Illuminate\Console\Command;

class VerifierPairs extends Command
{
    protected $signature = 'babel:verifier-pairs';

    protected $description = 'Vérifie l\'identité et l\'état de chaque bibliothèque paire du réseau';

    public function handle(ReseauSyncService $sync): int
    {
        $bilan = $sync->verifierPairs();

        $this->info(sprintf(
            'Pairs vérifiés : %d (en ligne : %d, hors ligne : %d, clés changées : %d)',
            $bilan['verifies'],
            $bilan['en_ligne'],
            $bilan['hors_ligne'],
            $bilan['cles_changees'],
        ));

        return self::SUCCESS;
    }
}
