<?php

namespace App\Filament\Resources\Proposals\Tables;

use App\Enums\ProposalCategory;
use App\Enums\ProposalStatus;
use App\Models\Proposal;
use App\Support\Money;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ProposalsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Mã phiếu')->placeholder('Nháp')->searchable()->sortable(),
                TextColumn::make('project.name')->label('Dự án')->sortable()->visibleFrom('md'),
                TextColumn::make('title')->label('Đề xuất')->limit(50)->tooltip(fn (Proposal $record) => $record->title)->searchable()->wrap(),
                TextColumn::make('amount')->label('Số tiền')->formatStateUsing(fn (int $state) => Money::vnd($state))->alignEnd()->sortable(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('current_level')
                    ->label('Tiến độ')
                    ->state(fn (Proposal $record) => match ($record->status) {
                        ProposalStatus::Pending => "Chờ cấp {$record->current_level}/{$record->required_levels}",
                        ProposalStatus::Approved => "Đủ {$record->required_levels}/{$record->required_levels} cấp",
                        default => '—',
                    }),
                TextColumn::make('requester.name')->label('Người lập')->toggleable()->visibleFrom('lg'),
                TextColumn::make('submitted_at')->label('Nộp lúc')->dateTime('d/m/Y H:i')->placeholder('-')->sortable()->visibleFrom('lg'),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(ProposalStatus::class),
                SelectFilter::make('project_id')->label('Dự án')->relationship('project', 'name'),
                SelectFilter::make('category')->label('Loại')->options(ProposalCategory::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
