<?php

namespace App\Filament\Resources\ApprovalDelegations\Pages;

use App\Exceptions\DelegationException;
use App\Filament\Resources\ApprovalDelegations\ApprovalDelegationResource;
use App\Models\User;
use App\Services\ApprovalDelegations;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateApprovalDelegation extends CreateRecord
{
    protected static string $resource = ApprovalDelegationResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Ủy quyền ký thay';
    }

    /** Mọi kiểm tra (trùng ngày, quá hạn, quyền tạo hộ) nằm trong service; form chỉ là lối vào. */
    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();

        try {
            return app(ApprovalDelegations::class)->grant(
                $user,
                User::query()->findOrFail($user->is_admin ? ($data['delegator_id'] ?? $user->id) : $user->id),
                User::query()->findOrFail($data['delegate_id']),
                $data['starts_on'],
                $data['ends_on'],
                $data['reason'] ?? null,
            );
        } catch (DelegationException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            $this->halt();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Đã tạo ủy quyền và báo cho người ký thay.';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
