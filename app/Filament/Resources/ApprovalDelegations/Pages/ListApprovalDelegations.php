<?php

namespace App\Filament\Resources\ApprovalDelegations\Pages;

use App\Filament\Resources\ApprovalDelegations\ApprovalDelegationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListApprovalDelegations extends ListRecords
{
    protected static string $resource = ApprovalDelegationResource::class;

    public function getSubheading(): ?string
    {
        return 'Khi nghỉ phép hoặc đi công tác, ủy quyền cho người khác ký thay trong những ngày đó. Người ký thay dùng mã xác thực của chính họ; nhật ký và bản in ghi rõ "thay mặt".';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Ủy quyền ký thay'),
        ];
    }
}
