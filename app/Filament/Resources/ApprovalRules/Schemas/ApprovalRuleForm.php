<?php

namespace App\Filament\Resources\ApprovalRules\Schemas;

use App\Models\ApprovalRule;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;

class ApprovalRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        // Bậc cuối (không giới hạn) luôn phải tồn tại: không đổi mốc của nó thành con số
        $isTopTier = fn (?ApprovalRule $record) => $record !== null && $record->limit_amount === null;

        return $schema
            ->components([
                TextInput::make('limit_amount')
                    ->label('Mốc trên của bậc (₫)')
                    ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
                    ->stripCharacters('.')
                    ->numeric()
                    ->minValue(1)
                    ->suffix('₫')
                    ->required(fn (?ApprovalRule $record) => ! $isTopTier($record))
                    ->disabled($isTopTier)
                    ->unique(ignoreRecord: true)
                    ->placeholder(fn (?ApprovalRule $record) => $isTopTier($record) ? 'Không giới hạn' : null)
                    ->helperText('Phiếu có số tiền nhỏ hơn hoặc bằng mốc này thuộc bậc này.'),
                TextInput::make('levels')
                    ->label('Số cấp duyệt')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(10)
                    ->required(),
            ]);
    }
}
