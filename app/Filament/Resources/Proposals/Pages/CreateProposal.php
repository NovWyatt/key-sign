<?php

namespace App\Filament\Resources\Proposals\Pages;

use App\Exceptions\ProposalException;
use App\Filament\Resources\Proposals\ProposalResource;
use App\Services\AttachmentStorage;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;

class CreateProposal extends CreateRecord
{
    protected static string $resource = ProposalResource::class;

    /** @var list<string> file báo giá đã lưu tạm, chờ gắn vào phiếu sau khi phiếu được tạo */
    protected array $quotationPaths = [];

    /** @var array<string, string> đường dẫn đã lưu -> tên file gốc */
    protected array $quotationNames = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->quotationPaths = array_values(Arr::wrap(Arr::pull($data, 'quotation_files')));
        $this->quotationNames = Arr::wrap(Arr::pull($data, 'quotation_names'));
        $data['requester_id'] = auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        $storage = app(AttachmentStorage::class);
        $problems = [];

        foreach ($this->quotationPaths as $path) {
            $name = $this->quotationNames[$path] ?? $this->quotationNames[basename($path)] ?? basename($path);

            try {
                $storage->register($this->record, auth()->user(), $path, $name);
            } catch (ProposalException $e) {
                $problems[] = "{$name}: {$e->getMessage()}";
            }
        }

        if ($problems !== []) {
            Notification::make()
                ->danger()
                ->title('Có file báo giá không nhận được')
                ->body(implode("\n", $problems).' Hãy thêm lại ở mục Tệp đính kèm.')
                ->persistent()
                ->send();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Đã lưu nháp. Kiểm tra lại rồi bấm "Nộp phiếu" để gửi đi duyệt.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
