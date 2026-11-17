<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TexteBanniResource\Pages;
use App\Models\TexteBanni;
use App\Services\Babel\ModerationService;
use Babel\Moteur\Moteur;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TexteBanniResource extends Resource
{
    protected static ?string $model = TexteBanni::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    protected static ?string $navigationLabel = 'Textes bannis';

    protected static ?string $modelLabel = 'Texte banni';

    protected static ?string $pluralModelLabel = 'Textes bannis';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('texte')
                    ->label('Texte à bannir (sera normalisé automatiquement)')
                    ->required()
                    ->maxLength(3200)
                    ->rows(4)
                    ->columnSpanFull(),
                Textarea::make('motif')
                    ->label('Motif (facultatif)')
                    ->maxLength(500)
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('texte')
                    ->label('Texte normalisé')
                    ->limit(60)
                    ->searchable(),
                TextColumn::make('origine.nom')
                    ->label('Origine')
                    ->sortable(),
                TextColumn::make('statut')
                    ->label('Statut')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'applique' => 'danger',
                        'propose' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('motif')
                    ->label('Motif')
                    ->limit(40)
                    ->placeholder('—'),
                TextColumn::make('decide_le')
                    ->label('Décidé le')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('statut')
                    ->label('Statut')
                    ->options([
                        'propose' => 'Proposé',
                        'applique' => 'Appliqué',
                        'rejete' => 'Rejeté',
                    ]),
                TernaryFilter::make('origine_locale')
                    ->label('Origine')
                    ->placeholder('Toutes')
                    ->trueLabel('Locale')
                    ->falseLabel('Pair du réseau')
                    ->queries(
                        true: fn (Builder $q) => $q->whereHas('origine', fn ($o) => $o->where('est_locale', true)),
                        false: fn (Builder $q) => $q->whereHas('origine', fn ($o) => $o->where('est_locale', false)),
                    ),
            ])
            ->recordActions([
                Action::make('apercu')
                    ->label('Aperçu')
                    ->icon(Heroicon::OutlinedMagnifyingGlass)
                    ->color('info')
                    ->visible(fn (TexteBanni $record): bool => $record->statut === 'propose')
                    ->action(function (TexteBanni $record, Moteur $moteur): void {
                        $exact = $moteur->chercher($record->texte, 'exact');
                        $bruit = $moteur->chercher($record->texte, 'bruit');

                        Notification::make()
                            ->title('Adresses locales correspondantes')
                            ->body("Mode exact : {$exact}\nMode bruit : {$bruit}")
                            ->info()
                            ->persistent()
                            ->send();
                    }),
                Action::make('appliquer')
                    ->label('Appliquer')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (TexteBanni $record): bool => $record->statut === 'propose')
                    ->action(fn (TexteBanni $record, ModerationService $moderation, Moteur $moteur) => $moderation->appliquerTexteBanni($record, $moteur)),
                Action::make('rejeter')
                    ->label('Rejeter')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (TexteBanni $record): bool => $record->statut === 'propose')
                    ->action(fn (TexteBanni $record, ModerationService $moderation) => $moderation->rejeterTexteBanni($record)),
                Action::make('lever')
                    ->label('Lever le bannissement')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (TexteBanni $record): bool => $record->statut === 'applique')
                    ->action(fn (TexteBanni $record, ModerationService $moderation, Moteur $moteur) => $moderation->leverBannissement($record, $moteur)),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTextesBannis::route('/'),
            'create' => Pages\CreateTexteBanni::route('/create'),
        ];
    }
}
