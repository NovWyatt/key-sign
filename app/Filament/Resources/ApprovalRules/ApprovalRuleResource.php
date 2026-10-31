<?php

namespace App\Filament\Resources\ApprovalRules;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\ApprovalRules\Pages\CreateApprovalRule;
use App\Filament\Resources\ApprovalRules\Pages\EditApprovalRule;
use App\Filament\Resources\ApprovalRules\Pages\ListApprovalRules;
use App\Filament\Resources\ApprovalRules\Schemas\ApprovalRuleForm;
use App\Filament\Resources\ApprovalRules\Tables\ApprovalRulesTable;
use App\Models\ApprovalRule;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ApprovalRuleResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = ApprovalRule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Quản trị';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'ngưỡng duyệt';

    protected static ?string $pluralModelLabel = 'Ngưỡng duyệt';

    protected static bool $hasTitleCaseModelLabel = false;

    public static function form(Schema $schema): Schema
    {
        return ApprovalRuleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ApprovalRulesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApprovalRules::route('/'),
            'create' => CreateApprovalRule::route('/create'),
            'edit' => EditApprovalRule::route('/{record}/edit'),
        ];
    }
}
