<?php

namespace App\Filament\Resources\TexteBanniResource\Pages;

use App\Filament\Resources\TexteBanniResource;
use App\Services\Babel\ModerationService;
use Babel\Moteur\Moteur;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTexteBanni extends CreateRecord
{
    protected static string $resource = TexteBanniResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(ModerationService::class)->bannirLocalement(
            (string) $data['texte'],
            $data['motif'] ?? null,
            app(Moteur::class),
        );
    }
}
