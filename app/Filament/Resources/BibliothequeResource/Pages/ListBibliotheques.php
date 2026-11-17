<?php

namespace App\Filament\Resources\BibliothequeResource\Pages;

use App\Filament\Resources\BibliothequeResource;
use App\Services\Babel\ReseauSyncService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListBibliotheques extends ListRecords
{
    protected static string $resource = BibliothequeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('synchroniser')
                ->label('Synchroniser le réseau')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('primary')
                ->action(function (ReseauSyncService $sync): void {
                    $bilanPairs = $sync->verifierPairs();
                    $bilanBannis = $sync->releverTextesBannis();

                    Notification::make()
                        ->title('Synchronisation réseau terminée')
                        ->body(sprintf(
                            '%d pair(s) vérifié(s) (%d en ligne, %d clé(s) changée(s)), %d nouveau(x) texte(s) banni(s) proposé(s).',
                            $bilanPairs['verifies'],
                            $bilanPairs['en_ligne'],
                            $bilanPairs['cles_changees'],
                            $bilanBannis['nouveaux'],
                        ))
                        ->success()
                        ->send();
                }),
        ];
    }
}
