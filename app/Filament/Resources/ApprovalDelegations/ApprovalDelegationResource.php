<?php

namespace App\Filament\Resources\ApprovalDelegations;

use App\Filament\Resources\ApprovalDelegations\Pages\CreateApprovalDelegation;
use App\Filament\Resources\ApprovalDelegations\Pages\ListApprovalDelegations;
use App\Filament\Resources\ApprovalDelegations\Schemas\ApprovalDelegationForm;
use App\Filament\Resources\ApprovalDelegations\Tables\ApprovalDelegationsTable;
use App\Models\ApprovalDelegation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Ủy quyền duyệt khi vắng. Ai cũng chỉ thấy ủy quyền mình liên quan; quản trị viên thấy hết. */
class ApprovalDelegationResource extends Resource
{
    protected static ?string $model = ApprovalDelegation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'ủy quyền duyệt';

    protected static ?string $pluralModelLabel = 'Ủy quyền duyệt';

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()
            ->when(! $user->is_admin, fn (Builder $query) => $query->where(fn (Builder $q) => $q
                ->where('delegator_id', $user->id)
                ->orWhere('delegate_id', $user->id)));
    }

    public static function form(Schema $schema): Schema
    {
        return ApprovalDelegationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ApprovalDelegationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApprovalDelegations::route('/'),
            'create' => CreateApprovalDelegation::route('/create'),
        ];
    }
}
