<?php

namespace App\Filament\Resources\ApprovalDelegations\Tables;

use App\Exceptions\DelegationException;
use App\Models\ApprovalDelegation;
use App\Services\ApprovalDelegations;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ApprovalDelegationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['delegator', 'delegate', 'creator', 'revoker']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('delegator.name')->label('Người vắng')->description(fn (ApprovalDelegation $record) => $record->delegator->position)->searchable(),
                TextColumn::make('delegate.name')->label('Người ký thay')->description(fn (ApprovalDelegation $record) => $record->delegate->position)->searchable(),
                TextColumn::make('starts_on')->label('Từ ngày')->date('d/m/Y')->sortable(),
                TextColumn::make('ends_on')->label('Đến hết ngày')->date('d/m/Y')->sortable(),
                TextColumn::make('state')
                    ->label('Trạng thái')
                    ->badge()
                    ->state(fn (ApprovalDelegation $record) => $record->stateLabel())
                    ->color(fn (ApprovalDelegation $record) => $record->stateColor()),
                TextColumn::make('reason')->label('Lý do')->placeholder('-')->limit(60)->wrap()->visibleFrom('md'),
                TextColumn::make('creator.name')->label('Người tạo')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('revoked_at')
                    ->label('Thu hồi lúc')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (ApprovalDelegation $record) => $record->revoker?->name)
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label('Thu hồi')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->visible(fn (ApprovalDelegation $record) => auth()->user()->can('revoke', $record))
                    ->requiresConfirmation()
                    ->modalHeading('Thu hồi ủy quyền?')
                    ->modalDescription(fn (ApprovalDelegation $record) => "Từ lúc này {$record->delegate->name} không ký thay {$record->delegator->name} được nữa. Những phiếu đã ký thay trước đó vẫn giữ nguyên.")
                    ->modalSubmitActionLabel('Thu hồi')
                    ->action(function (ApprovalDelegation $record) {
                        try {
                            app(ApprovalDelegations::class)->revoke($record, auth()->user());
                        } catch (DelegationException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            return;
                        }

                        Notification::make()->success()->title('Đã thu hồi ủy quyền.')->send();
                    }),
            ])
            ->emptyStateHeading('Chưa có ủy quyền nào')
            ->emptyStateDescription('Khi nghỉ phép hoặc đi công tác, bấm "Ủy quyền ký thay" để người khác duyệt thay trong những ngày đó.');
    }
}
