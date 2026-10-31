<?php

namespace App\Filament\Resources\Approvers;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Approvers\Pages\CreateApprover;
use App\Filament\Resources\Approvers\Pages\EditApprover;
use App\Filament\Resources\Approvers\Pages\ListApprovers;
use App\Filament\Resources\Approvers\Schemas\ApproverForm;
use App\Filament\Resources\Approvers\Tables\ApproversTable;
use App\Models\Approver;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ApproverResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Approver::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Quản trị';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'người duyệt';

    protected static ?string $pluralModelLabel = 'Người duyệt';

    protected static bool $hasTitleCaseModelLabel = false;

    public static function form(Schema $schema): Schema
    {
        return ApproverForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ApproversTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApprovers::route('/'),
            'create' => CreateApprover::route('/create'),
            'edit' => EditApprover::route('/{record}/edit'),
        ];
    }
}
