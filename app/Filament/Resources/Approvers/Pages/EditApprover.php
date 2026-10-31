<?php

namespace App\Filament\Resources\Approvers\Pages;

use App\Filament\Resources\Approvers\ApproverResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditApprover extends EditRecord
{
    protected static string $resource = ApproverResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
