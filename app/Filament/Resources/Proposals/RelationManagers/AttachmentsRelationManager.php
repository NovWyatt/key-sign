<?php

namespace App\Filament\Resources\Proposals\RelationManagers;

use App\Exceptions\ProposalException;
use App\Models\ProposalAttachment;
use App\Services\AttachmentStorage;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;

class AttachmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'attachments';

    protected static ?string $title = 'Tệp đính kèm';

    protected static ?string $modelLabel = 'tệp';

    /** Chỉ người lập, khi phiếu còn sửa được, mới thêm/xóa file; người khác chỉ xem và tải. */
    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('update', $this->getOwnerRecord());
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('original_name')
            ->defaultSort('id')
            ->columns([
                TextColumn::make('original_name')
                    ->label('Tên file')
                    ->url(fn (ProposalAttachment $record) => $record->url())
                    ->openUrlInNewTab()
                    ->wrap(),
                TextColumn::make('kind')
                    ->label('Loại')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'quotation' ? 'Báo giá' : 'Tài liệu khác')
                    ->color(fn (string $state) => $state === 'quotation' ? 'primary' : 'gray'),
                TextColumn::make('size')->label('Dung lượng')->formatStateUsing(fn (int $state) => Number::fileSize($state, precision: 1)),
                TextColumn::make('sha256')->label('SHA-256')->limit(12)->tooltip(fn (ProposalAttachment $record) => $record->sha256)->copyable()->fontFamily('mono'),
                TextColumn::make('uploader.name')->label('Người tải lên'),
                TextColumn::make('created_at')->label('Lúc')->dateTime('d/m/Y H:i'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Thêm file')
                    ->modalHeading('Thêm file đính kèm')
                    ->schema([
                        Select::make('kind')
                            ->label('Loại')
                            ->options(['quotation' => 'Báo giá', 'other' => 'Tài liệu khác'])
                            ->default('quotation')
                            ->required(),
                        FileUpload::make('path')
                            ->label('File (PDF, JPG, PNG, XLSX, DOCX; tối đa 10 MB)')
                            ->required()
                            ->disk(config('key-sign.attachments.disk'))
                            ->directory('proposals/tmp')
                            ->visibility('private')
                            ->maxSize(config('key-sign.attachments.max_kb'))
                            ->acceptedFileTypes(array_values(array_unique(array_merge(...array_values(config('key-sign.attachments.types'))))))
                            ->storeFileNamesIn('original_name'),
                    ])
                    ->using(function (array $data, CreateAction $action): ProposalAttachment {
                        try {
                            return app(AttachmentStorage::class)->register(
                                $this->getOwnerRecord(),
                                auth()->user(),
                                $data['path'],
                                $data['original_name'] ?? basename($data['path']),
                                $data['kind'],
                            );
                        } catch (ProposalException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                            $action->halt();
                        }
                    }),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('Tải về')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(fn (ProposalAttachment $record) => $record->url(download: true)),
                DeleteAction::make(),
            ]);
    }
}
