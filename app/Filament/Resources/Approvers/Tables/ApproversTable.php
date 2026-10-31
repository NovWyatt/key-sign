<?php

namespace App\Filament\Resources\Approvers\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ApproversTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['project', 'user'])->orderByRaw('project_id nulls first')->orderBy('level'))
            ->columns([
                TextColumn::make('project.name')->label('Dự án')->placeholder('Chung toàn công ty')->badge()->color('gray'),
                TextColumn::make('level')->label('Cấp')->formatStateUsing(fn (int $state) => "Cấp {$state}"),
                TextColumn::make('user.name')->label('Người duyệt')->searchable(),
                TextColumn::make('user.position')->label('Chức danh')->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('project_id')->label('Dự án')->relationship('project', 'name'),
                SelectFilter::make('level')->label('Cấp')->options([1 => 'Cấp 1', 2 => 'Cấp 2', 3 => 'Cấp 3', 4 => 'Cấp 4']),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription('Bỏ giao cấp duyệt này. Lịch sử duyệt trước đây không bị ảnh hưởng.'),
            ]);
    }
}
