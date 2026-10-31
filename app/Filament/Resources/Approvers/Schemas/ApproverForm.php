<?php

namespace App\Filament\Resources\Approvers\Schemas;

use App\Models\ApprovalRule;
use App\Models\Approver;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ApproverForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('project_id')
                    ->label('Áp dụng cho dự án')
                    ->relationship('project', 'name')
                    ->placeholder('Chung toàn công ty')
                    ->searchable()
                    ->preload()
                    ->helperText('Để trống = người duyệt chung cho mọi dự án. Dự án nào có người duyệt riêng ở một cấp thì cấp đó chỉ dùng người riêng.'),
                Select::make('level')
                    ->label('Cấp duyệt')
                    ->options(fn () => collect(range(1, max(1, (int) ApprovalRule::max('levels'))))
                        ->mapWithKeys(fn (int $level) => [$level => "Cấp {$level}"]))
                    ->required(),
                Select::make('user_id')
                    ->label('Người duyệt')
                    ->relationship('user', 'name', fn ($query) => $query->where('is_active', true))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->helperText('Một cấp có thể giao cho nhiều người; ai duyệt trước thì tính.')
                    ->rules([
                        fn (Get $get, ?Approver $record): Closure => function (string $attribute, $value, Closure $fail) use ($get, $record) {
                            $taken = Approver::query()
                                ->where('project_id', $get('project_id') ?: null)
                                ->where('level', $get('level'))
                                ->where('user_id', $value)
                                ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
                                ->exists();

                            if ($taken) {
                                $fail('Người này đã được giao cấp này rồi.');
                            }
                        },
                    ]),
            ]);
    }
}
