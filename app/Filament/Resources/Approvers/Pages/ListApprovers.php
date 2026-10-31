<?php

namespace App\Filament\Resources\Approvers\Pages;

use App\Filament\Resources\Approvers\ApproverResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListApprovers extends ListRecords
{
    protected static string $resource = ApproverResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
