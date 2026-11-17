<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BibliothequeResource\Pages;
use App\Models\Bibliotheque;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BibliothequeResource extends Resource
{
    protected static ?string $model = Bibliotheque::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $navigationLabel = 'État du réseau';

    protected static ?string $modelLabel = 'Bibliothèque';

    protected static ?string $pluralModelLabel = 'Bibliothèques du réseau';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('identifiant')
                    ->label('Identifiant')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nom')
                    ->label('Nom')
                    ->searchable(),
                IconColumn::make('est_locale')
                    ->label('Locale')
                    ->boolean(),
                TextColumn::make('url_actuelle')
                    ->label('URL actuelle')
                    ->limit(40),
                TextColumn::make('etat')
                    ->label('État')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'en_ligne' => 'success',
                        'hors_ligne' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('echecs_consecutifs')
                    ->label('Échecs')
                    ->numeric(),
                TextColumn::make('dernier_contact_le')
                    ->label('Dernier contact')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),
                TextColumn::make('cle_changee_le')
                    ->label('Alerte clé')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state !== null ? 'Clé modifiée !' : 'OK')
                    ->getStateUsing(fn (Bibliotheque $record): ?string => $record->cle_changee_le?->toIso8601String())
                    ->color(fn ($state): string => $state !== null ? 'danger' : 'success'),
            ])
            ->defaultSort('est_locale', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBibliotheques::route('/'),
        ];
    }
}
