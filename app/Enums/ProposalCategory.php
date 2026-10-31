<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProposalCategory: string implements HasLabel
{
    case Purchase = 'purchase';
    case Repair = 'repair';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Purchase => 'Mua sắm',
            self::Repair => 'Sửa chữa',
            self::Other => 'Khác',
        };
    }
}
