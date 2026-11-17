<?php

namespace App\Filament\Resources\TexteBanniResource\Pages;

use App\Filament\Resources\TexteBanniResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTextesBannis extends ListRecords
{
    protected static string $resource = TexteBanniResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Bannir un texte'),
        ];
    }
}
