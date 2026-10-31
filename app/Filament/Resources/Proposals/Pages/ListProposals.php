<?php

namespace App\Filament\Resources\Proposals\Pages;

use App\Enums\ProposalStatus;
use App\Filament\Resources\Proposals\ProposalResource;
use App\Models\Proposal;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListProposals extends ListRecords
{
    protected static string $resource = ProposalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Lập đề xuất'),
        ];
    }

    public function getTabs(): array
    {
        $user = auth()->user();

        return [
            'awaiting' => Tab::make('Chờ tôi duyệt')
                ->icon(Heroicon::OutlinedClock)
                ->badge(fn () => Proposal::query()->awaitingDecisionBy($user)->count() ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->awaitingDecisionBy($user)),
            'mine' => Tab::make('Của tôi')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('requester_id', $user->id)),
            'pending' => Tab::make('Đang chờ duyệt')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ProposalStatus::Pending->value)),
            'all' => Tab::make('Tất cả'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return Proposal::query()->awaitingDecisionBy(auth()->user())->exists() ? 'awaiting' : 'all';
    }
}
