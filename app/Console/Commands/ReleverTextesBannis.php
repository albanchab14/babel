<?php

namespace App\Console\Commands;

use App\Services\Babel\ReseauSyncService;
use Illuminate\Console\Command;

class ReleverTextesBannis extends Command
{
    protected $signature = 'babel:relever-textes-bannis';

    protected $description = 'Relève les textes bannis publiés par les bibliothèques paires en ligne';

    public function handle(ReseauSyncService $sync): int
    {
        $bilan = $sync->releverTextesBannis();

        $this->info(sprintf(
            'Pairs interrogés : %d, nouveaux textes bannis proposés : %d',
            $bilan['pairs_interroges'],
            $bilan['nouveaux'],
        ));

        return self::SUCCESS;
    }
}
