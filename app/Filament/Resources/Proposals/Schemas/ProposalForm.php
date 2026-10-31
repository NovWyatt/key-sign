<?php

namespace App\Filament\Resources\Proposals\Schemas;

use App\Enums\ProposalCategory;
use App\Models\Project;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class ProposalForm
{
    /** Chặn ký tự điều khiển (trừ xuống dòng, tab) lọt vào nội dung được băm và lưu jsonb. */
    private const NO_CONTROL_CHARS = 'regex:/^[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F]*$/u';

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Nội dung đề xuất')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('project_id')
                            ->label('Dự án')
                            ->options(fn () => self::myProjects())
                            ->default(fn () => self::myProjects()->count() === 1 ? self::myProjects()->keys()->first() : null)
                            // Kiểm tra lại ở server: chỉ được lập phiếu cho dự án mình là thành viên
                            ->rule(fn () => Rule::exists('project_user', 'project_id')->where('user_id', auth()->id()))
                            ->required(),
                        Select::make('category')
                            ->label('Loại đề xuất')
                            ->options(ProposalCategory::class)
                            ->default(ProposalCategory::Purchase)
                            ->required(),
                        TextInput::make('title')
                            ->label('Đề xuất mua / sửa gì')
                            ->placeholder('Ví dụ: Thay bơm nước sinh hoạt tầng hầm B2')
                            ->required()
                            ->maxLength(200)
                            ->rule(self::NO_CONTROL_CHARS)
                            ->columnSpanFull(),
                        TextInput::make('amount')
                            ->label('Số tiền (theo báo giá)')
                            ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
                            ->stripCharacters('.')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(1_000_000_000_000)
                            ->suffix('₫')
                            ->required(),
                        Textarea::make('description')
                            ->label('Mô tả chi tiết và lý do')
                            ->placeholder('Hiện trạng, số lượng, quy cách, vì sao cần làm, đơn vị báo giá...')
                            ->required()
                            ->rows(5)
                            ->maxLength(5000)
                            ->rule(self::NO_CONTROL_CHARS)
                            ->columnSpanFull(),
                    ]),
                Section::make('File báo giá')
                    ->description('Bắt buộc. PDF, ảnh JPG/PNG, Excel (.xlsx) hoặc Word (.docx), tối đa 10 MB mỗi file.')
                    ->visibleOn('create')
                    ->columnSpanFull()
                    ->schema([
                        FileUpload::make('quotation_files')
                            ->hiddenLabel()
                            ->multiple()
                            ->maxFiles(5)
                            ->required()
                            ->disk(config('key-sign.attachments.disk'))
                            ->directory('proposals/tmp')
                            ->visibility('private')
                            ->maxSize(config('key-sign.attachments.max_kb'))
                            ->acceptedFileTypes(array_values(array_unique(array_merge(...array_values(config('key-sign.attachments.types'))))))
                            ->storeFileNamesIn('quotation_names'),
                    ]),
            ]);
    }

    /** @return Collection<int, string> */
    private static function myProjects(): Collection
    {
        return Project::query()
            ->where('is_active', true)
            ->whereHas('members', fn ($query) => $query->whereKey(auth()->id()))
            ->orderBy('name')
            ->pluck('name', 'id');
    }
}
