<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum RoleUtilisateur: string implements HasColor, HasLabel
{
    case Membre = 'membre';
    case Admin = 'admin';

    public function getLabel(): string
    {
        return match ($this) {
            self::Membre => 'Membre',
            self::Admin => 'Administrateur',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Membre => 'gray',
            self::Admin => 'warning',
        };
    }
}
