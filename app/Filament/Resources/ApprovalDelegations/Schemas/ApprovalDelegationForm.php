<?php

namespace App\Filament\Resources\ApprovalDelegations\Schemas;

use App\Models\ApprovalDelegation;
use App\Models\User;
use App\Services\ApprovalDelegations;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class ApprovalDelegationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                // Người thường chỉ ủy quyền phần của mình; quản trị viên tạo hộ được cho người đang vắng
                Select::make('delegator_id')
                    ->label('Người vắng (ủy quyền)')
                    ->options(fn () => User::query()->where('is_active', true)->whereHas('approverAssignments')->orderBy('name')->pluck('name', 'id'))
                    ->default(fn () => auth()->id())
                    ->searchable()
                    ->required()
                    ->live()
                    ->visible(fn () => auth()->user()->is_admin)
                    ->columnSpanFull(),
                Select::make('delegate_id')
                    ->label('Người ký thay')
                    ->options(fn (Get $get) => User::query()
                        ->where('is_active', true)
                        ->whereKeyNot($get('delegator_id') ?: auth()->id())
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn (User $u) => [$u->id => filled($u->position) ? "{$u->name} · {$u->position}" : $u->name]))
                    ->searchable()
                    ->required()
                    ->helperText('Người này duyệt được các phiếu đang chờ người vắng, ở mọi cấp và mọi dự án người vắng phụ trách. Người vắng vẫn tự duyệt được; ai duyệt trước thì tính.')
                    ->columnSpanFull(),
                DatePicker::make('starts_on')
                    ->label('Từ ngày')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(fn () => ApprovalDelegation::today())
                    ->minDate(fn () => ApprovalDelegation::today())
                    ->required()
                    ->live(),
                DatePicker::make('ends_on')
                    ->label('Đến hết ngày')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->minDate(fn (Get $get) => $get('starts_on') ?: ApprovalDelegation::today())
                    ->maxDate(fn (Get $get) => Carbon::parse($get('starts_on') ?: ApprovalDelegation::today())->addDays(ApprovalDelegations::MAX_DAYS - 1)->toDateString())
                    ->afterOrEqual('starts_on')
                    ->required()
                    ->helperText('Tối đa '.ApprovalDelegations::MAX_DAYS.' ngày. Ủy quyền không sửa được; về sớm thì bấm "Thu hồi".'),
                Textarea::make('reason')
                    ->label('Lý do')
                    ->placeholder('Ví dụ: nghỉ phép, đi công tác Đà Nẵng')
                    ->maxLength(500)
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }
}
