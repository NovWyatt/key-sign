<?php

namespace App\Filament\Resources\Projects\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Mã dự án')
                    ->required()
                    ->maxLength(30)
                    ->unique(ignoreRecord: true),
                TextInput::make('name')
                    ->label('Tên dự án')
                    ->required()
                    ->maxLength(255),
                TextInput::make('address')
                    ->label('Địa chỉ')
                    ->maxLength(255)
                    ->columnSpanFull(),
                Select::make('members')
                    ->label('Người được lập đề xuất cho dự án')
                    ->relationship('members', 'name', fn ($query) => $query->where('is_active', true))
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->helperText('Người duyệt từng cấp được giao riêng ở mục "Người duyệt".')
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('Đang hoạt động')
                    ->helperText('Dự án không bị xóa vì còn lịch sử đề xuất; tắt đi là ngừng nhận đề xuất mới.')
                    ->default(true),
            ]);
    }
}
