<?php

namespace App\Filament\Resources\ApprovalRules\Tables;

use App\Models\ApprovalRule;
use App\Support\Money;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ApprovalRulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->description('Đổi ngưỡng chỉ áp dụng cho phiếu nộp từ lúc đó; phiếu đang chờ duyệt giữ nguyên chuỗi cấp đã chụp khi nộp.')
            ->modifyQueryUsing(fn ($query) => $query->orderByRaw('limit_amount asc nulls last'))
            ->paginated(false)
            ->columns([
                TextColumn::make('limit_amount')
                    ->label('Số tiền tới')
                    ->formatStateUsing(fn (?int $state) => $state === null ? 'Không giới hạn' : Money::vnd($state))
                    ->placeholder('Không giới hạn'),
                TextColumn::make('levels')
                    ->label('Số cấp duyệt')
                    ->formatStateUsing(fn (int $state) => "{$state} cấp"),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (ApprovalRule $record) => $record->limit_amount !== null),
            ]);
    }
}
