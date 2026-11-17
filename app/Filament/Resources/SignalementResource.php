<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SignalementResource\Pages;
use App\Models\Signalement;
use App\Services\Babel\ModerationService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SignalementResource extends Resource
{
    protected static ?string $model = Signalement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?string $navigationLabel = 'Signalements';

    protected static ?string $modelLabel = 'Signalement';

    protected static ?string $pluralModelLabel = 'Signalements';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('type_cible')
                    ->label('Type')
                    ->badge()
                    ->getStateUsing(function (Signalement $record): string {
                        if ($record->annotation_id !== null) {
                            return 'Annotation';
                        }
                        if ($record->collection_id !== null) {
                            return 'Collection';
                        }

                        return 'Lien court';
                    }),
                TextColumn::make('apercu')
                    ->label('Contenu signalé')
                    ->limit(60)
                    ->getStateUsing(function (Signalement $record): string {
                        if ($record->annotation !== null) {
                            return $record->annotation->contenu;
                        }
                        if ($record->collection !== null) {
                            return $record->collection->nom;
                        }
                        if ($record->lienCourt !== null) {
                            return '/l/'.$record->lienCourt->slug;
                        }

                        return '(Supprimé)';
                    }),
                TextColumn::make('etat_cible')
                    ->label('Visibilité')
                    ->badge()
                    ->getStateUsing(function (Signalement $record): string {
                        $cible = $record->annotation ?? $record->collection ?? $record->lienCourt;

                        return $cible?->masque_le !== null ? 'Masqué' : 'Visible';
                    })
                    ->color(fn (string $state): string => $state === 'Masqué' ? 'danger' : 'success'),
                TextColumn::make('motif')
                    ->label('Motif')
                    ->limit(50),
                TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'en_attente' => 'warning',
                        'traite' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('traitePar.pseudo')
                    ->label('Traité par')
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label('Signalé le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('statut')
                    ->label('Statut')
                    ->default('en_attente')
                    ->options([
                        'en_attente' => 'En attente',
                        'traite' => 'Traité',
                        'rejete' => 'Rejeté',
                    ]),
                SelectFilter::make('type')
                    ->label('Type de cible')
                    ->options([
                        'annotation' => 'Annotation',
                        'collection' => 'Collection',
                        'lien_court' => 'Lien court',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'annotation' => $query->whereNotNull('annotation_id'),
                            'collection' => $query->whereNotNull('collection_id'),
                            'lien_court' => $query->whereNotNull('lien_court_id'),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                Action::make('masquer')
                    ->label('Masquer le contenu')
                    ->icon(Heroicon::OutlinedEyeSlash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(fn (Signalement $record, ModerationService $moderation) => $moderation->masquerContenuSignalement($record, auth()->user())),
                Action::make('retablir')
                    ->label('Rétablir le contenu')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('success')
                    ->action(fn (Signalement $record, ModerationService $moderation) => $moderation->retablirContenuSignalement($record, auth()->user())),
                Action::make('rejeter')
                    ->label('Rejeter')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (Signalement $record): bool => $record->statut === 'en_attente')
                    ->action(fn (Signalement $record, ModerationService $moderation) => $moderation->rejeterSignalement($record, auth()->user())),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSignalements::route('/'),
        ];
    }
}
