<?php

namespace App\Filament\Widgets;

use App\Models\ActiviteJour;
use App\Models\Signalement;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BabelStatsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $totalComptes = User::count();
        $comptesActifs = User::whereNull('suspendu_le')->count();
        $aujourdHui = ActiviteJour::find(now()->toDateString());
        $totalPagesLues = (int) ActiviteJour::sum('pages_lues');
        $totalRecherches = (int) ActiviteJour::sum('recherches');
        $signalementsEnAttente = Signalement::where('statut', 'en_attente')->count();

        return [
            Stat::make('Comptes', (string) $totalComptes)
                ->description("{$comptesActifs} actif(s)"),
            Stat::make('Pages lues', (string) $totalPagesLues)
                ->description(($aujourdHui?->pages_lues ?? 0)." aujourd'hui"),
            Stat::make('Recherches', (string) $totalRecherches)
                ->description(($aujourdHui?->recherches ?? 0)." aujourd'hui"),
            Stat::make('Signalements en attente', (string) $signalementsEnAttente)
                ->color($signalementsEnAttente > 0 ? 'warning' : 'success'),
        ];
    }
}
