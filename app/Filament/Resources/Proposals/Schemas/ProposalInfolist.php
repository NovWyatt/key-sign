<?php

namespace App\Filament\Resources\Proposals\Schemas;

use App\Models\Proposal;
use App\Services\ApprovalLog;
use App\Support\Money;
use App\Support\ProposalProgress;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;

class ProposalInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Thông tin phiếu')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('code')->label('Mã phiếu')->placeholder('Chưa nộp')->weight(FontWeight::Bold)->copyable(),
                        TextEntry::make('status')->label('Trạng thái')->badge(),
                        TextEntry::make('amount')->label('Số tiền')->formatStateUsing(fn (int $state) => Money::vnd($state))->weight(FontWeight::Bold),
                        TextEntry::make('project.name')->label('Dự án'),
                        TextEntry::make('requester.name')->label('Người lập'),
                        TextEntry::make('category')->label('Loại')->badge()->color('gray'),
                        TextEntry::make('title')->label('Đề xuất')->columnSpanFull(),
                        TextEntry::make('description')
                            ->label('Mô tả chi tiết và lý do')
                            // Thoát HTML trước rồi mới đổi xuống dòng thành <br>: giữ xuống dòng mà không mở lỗ XSS
                            ->formatStateUsing(fn (string $state) => nl2br(e($state)))
                            ->html()
                            ->columnSpanFull(),
                        TextEntry::make('submitted_at')->label('Nộp lúc')->dateTime('d/m/Y H:i')->placeholder('Chưa nộp'),
                        TextEntry::make('round')->label('Lần nộp')->formatStateUsing(fn (int $state) => $state === 0 ? 'Chưa nộp' : "Lần {$state}"),
                        TextEntry::make('decided_at')->label('Kết thúc lúc')->dateTime('d/m/Y H:i')->placeholder('-'),
                    ]),
                Section::make('Tiến trình duyệt')
                    ->columnSpanFull()
                    ->schema([
                        ViewEntry::make('progress')
                            ->hiddenLabel()
                            ->state(fn (Proposal $record) => ProposalProgress::for($record))
                            ->view('filament.proposals.progress'),
                    ]),
                Section::make('Nhật ký ký duyệt')
                    ->description('Mỗi dòng lưu nội dung phiếu và mã băm từng file tại lúc thao tác, nối chuỗi băm với dòng trước.')
                    ->collapsible()
                    ->columnSpanFull()
                    ->visible(fn (Proposal $record) => $record->round > 0)
                    ->schema([
                        ViewEntry::make('log')
                            ->hiddenLabel()
                            ->state(fn (Proposal $record) => [
                                'entries' => $record->approvals()->with('actor')->get(),
                                'integrity' => app(ApprovalLog::class)->verify($record),
                            ])
                            ->view('filament.proposals.log'),
                    ]),
            ]);
    }
}
