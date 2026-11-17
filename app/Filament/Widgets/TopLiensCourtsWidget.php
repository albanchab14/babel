<?php

namespace App\Filament\Widgets;

use App\Models\LienCourt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class TopLiensCourtsWidget extends TableWidget
{
    protected static ?string $heading = 'Top 5 des liens courts les plus partagés';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                LienCourt::query()
                    ->with(['adresse.bibliotheque', 'collection'])
                    ->orderByDesc('visites')
                    ->limit(5),
            )
            ->columns([
                TextColumn::make('slug')
                    ->label('Slug'),
                TextColumn::make('cible')
                    ->label('Cible')
                    ->getStateUsing(function (LienCourt $record): string {
                        if ($record->adresse !== null) {
                            return $record->adresse->bibliotheque->identifiant.' : '.$record->adresse->formater();
                        }

                        return 'Collection : '.($record->collection?->nom ?? $record->collection_id);
                    }),
                TextColumn::make('visites')
                    ->label('Visites')
                    ->numeric(),
            ])
            ->paginated(false);
    }
}
