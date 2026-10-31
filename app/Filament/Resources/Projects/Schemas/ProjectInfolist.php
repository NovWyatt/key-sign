<?php

namespace App\Filament\Resources\Projects\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class ProjectInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('code')->label('Mã dự án'),
                TextEntry::make('name')->label('Tên dự án'),
                TextEntry::make('address')->label('Địa chỉ')->placeholder('-'),
                IconEntry::make('is_active')->label('Đang hoạt động')->boolean(),
                TextEntry::make('members.name')->label('Người được lập đề xuất')->badge()->placeholder('Chưa có')->columnSpanFull(),
            ]);
    }
}
