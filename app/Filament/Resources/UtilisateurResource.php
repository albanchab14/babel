<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UtilisateurResource\Pages;
use App\Models\User;
use App\Services\Babel\ModerationService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UtilisateurResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Comptes';

    protected static ?string $modelLabel = 'Compte';

    protected static ?string $pluralModelLabel = 'Comptes';

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('pseudo')
                    ->label('Pseudo')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('role')
                    ->label('Rôle')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'admin' ? 'warning' : 'gray'),
                TextColumn::make('suspendu_le')
                    ->label('État')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state === null ? 'Actif' : 'Suspendu')
                    ->getStateUsing(fn (User $record): string => $record->suspendu_le === null ? 'Actif' : 'Suspendu')
                    ->color(fn (string $state): string => $state === 'Actif' ? 'success' : 'danger'),
                TextColumn::make('derniere_connexion_le')
                    ->label('Dernière connexion')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Jamais')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Créé le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->label('Rôle')
                    ->options([
                        'membre' => 'Membre',
                        'admin' => 'Administrateur',
                    ]),
                TernaryFilter::make('suspendu')
                    ->label('État du compte')
                    ->placeholder('Tous')
                    ->trueLabel('Suspendus')
                    ->falseLabel('Actifs')
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotNull('suspendu_le'),
                        false: fn (Builder $q) => $q->whereNull('suspendu_le'),
                    ),
            ])
            ->recordActions([
                Action::make('suspendre')
                    ->label('Suspendre')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => $record->suspendu_le === null && $record->id !== auth()->id())
                    ->action(fn (User $record, ModerationService $moderation) => $moderation->suspendreUtilisateur($record)),
                Action::make('retablir')
                    ->label('Rétablir')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (User $record): bool => $record->suspendu_le !== null)
                    ->action(fn (User $record, ModerationService $moderation) => $moderation->retablirUtilisateur($record)),
                Action::make('promouvoir')
                    ->label('Promouvoir admin')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => $record->role !== 'admin')
                    ->action(fn (User $record) => $record->forceFill(['role' => 'admin'])->save()),
                Action::make('retrograder')
                    ->label('Rétrograder')
                    ->icon(Heroicon::OutlinedUser)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => $record->role === 'admin' && $record->id !== auth()->id())
                    ->action(fn (User $record) => $record->forceFill(['role' => 'membre'])->save()),
                DeleteAction::make()
                    ->label('Supprimer')
                    ->visible(fn (User $record): bool => $record->id !== auth()->id()),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUtilisateurs::route('/'),
        ];
    }
}
