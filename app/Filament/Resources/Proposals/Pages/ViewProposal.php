<?php

namespace App\Filament\Resources\Proposals\Pages;

use App\Enums\ProposalStatus;
use App\Exceptions\ProposalException;
use App\Filament\Resources\Proposals\ProposalResource;
use App\Models\Proposal;
use App\Services\ProposalWorkflow;
use App\Services\SignatureConfirmation;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewProposal extends ViewRecord
{
    protected static string $resource = ProposalResource::class;

    public function getTitle(): string
    {
        return $this->proposal()->code ? "Phiếu {$this->proposal()->code}" : 'Phiếu nháp';
    }

    public function getSubheading(): ?string
    {
        $proposal = $this->proposal();

        return match (true) {
            $proposal->status->isEditable() && ! $proposal->quotations()->exists() => 'Phiếu chưa có file báo giá: thêm ở mục Tệp đính kèm bên dưới rồi mới nộp được.',
            $proposal->status->isEditable() => 'Phiếu chưa nộp. Kiểm tra lại nội dung và file báo giá rồi bấm "Nộp phiếu".',
            $proposal->status === ProposalStatus::Pending => "Đang chờ cấp {$proposal->current_level}/{$proposal->required_levels} duyệt.",
            default => null,
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->submitAction(),
            $this->approveAction(),
            $this->decisionAction('return', 'Trả về sửa', 'Cần sửa gì?', Heroicon::OutlinedArrowUturnLeft, 'warning',
                fn (ProposalWorkflow $workflow, string $reason) => $workflow->returnForRevision($this->proposal(), auth()->user(), $reason),
                'Đã trả phiếu về cho người lập.'),
            $this->decisionAction('reject', 'Từ chối', 'Lý do từ chối', Heroicon::OutlinedXCircle, 'danger',
                fn (ProposalWorkflow $workflow, string $reason) => $workflow->reject($this->proposal(), auth()->user(), $reason),
                'Đã từ chối phiếu.'),
            EditAction::make()->label('Sửa'),
            Action::make('pdf')
                ->label('Xuất PDF')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn () => $this->proposal()->round > 0)
                ->url(fn () => route('filament.admin.proposals.pdf', $this->proposal()), shouldOpenInNewTab: true),
            $this->cancelAction(),
            $this->deleteDraftAction(),
        ];
    }

    private function submitAction(): Action
    {
        return Action::make('submit')
            ->label(fn () => $this->proposal()->round > 0 ? 'Nộp lại' : 'Nộp phiếu')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn () => auth()->user()->can('update', $this->proposal()))
            ->requiresConfirmation()
            ->modalHeading('Nộp phiếu đi duyệt?')
            ->modalDescription('Sau khi nộp, nội dung và file báo giá bị khóa cho đến khi phiếu được duyệt xong, bị từ chối hoặc được trả về để sửa.')
            ->modalSubmitActionLabel('Nộp phiếu')
            ->action(fn () => $this->run(
                fn (ProposalWorkflow $workflow) => $workflow->submit($this->proposal(), auth()->user()),
                'Đã nộp phiếu, đang chờ cấp 1 duyệt.',
            ));
    }

    /** Duyệt = ký: người duyệt nhập mã TOTP mới, được kiểm tra ở server trước khi ghi nhật ký. */
    private function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Duyệt')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn () => $this->proposal()->canBeDecidedBy(auth()->user()))
            ->modalHeading(fn () => "Ký duyệt cấp {$this->proposal()->current_level}".$this->onBehalfSuffix())
            ->modalDescription('Nhập mã 6 số đang hiện trong ứng dụng xác thực của bạn. Mã vừa dùng để đăng nhập không dùng lại được, hãy chờ mã mới.')
            ->schema([
                TextInput::make('code')
                    ->label('Mã xác thực')
                    ->required()
                    ->length(6)
                    ->autocomplete('one-time-code')
                    ->extraInputAttributes(['inputmode' => 'numeric']),
                Textarea::make('comment')
                    ->label('Ý kiến (không bắt buộc)')
                    ->rows(2)
                    ->maxLength(1000),
            ])
            ->modalSubmitActionLabel('Ký duyệt')
            ->action(function (array $data, Action $action) {
                if (! app(SignatureConfirmation::class)->verifyTotp(auth()->user(), (string) $data['code'])) {
                    Notification::make()
                        ->danger()
                        ->title('Mã xác thực không đúng hoặc đã được dùng')
                        ->body('Chờ ứng dụng hiện mã mới rồi thử lại.')
                        ->send();

                    $action->halt(); // giữ hộp thoại mở để nhập lại
                }

                $this->run(
                    fn (ProposalWorkflow $workflow) => $workflow->approve($this->proposal(), auth()->user(), $data['comment'] ?? null, 'totp'),
                    'Đã ký duyệt.',
                );
            });
    }

    private function decisionAction(string $name, string $label, string $reasonLabel, Heroicon $icon, string $color, Closure $operation, string $success): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->visible(fn () => $this->proposal()->canBeDecidedBy(auth()->user()))
            ->modalHeading(fn () => "{$label} phiếu {$this->proposal()->code}".$this->onBehalfSuffix())
            ->schema([
                Textarea::make('reason')->label($reasonLabel)->required()->minLength(3)->maxLength(1000)->rows(3),
            ])
            ->modalSubmitActionLabel($label)
            ->action(fn (array $data) => $this->run(
                fn (ProposalWorkflow $workflow) => $operation($workflow, $data['reason']),
                $success,
            ));
    }

    private function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Hủy phiếu')
            ->color('gray')
            ->visible(function () {
                $proposal = $this->proposal();
                $user = auth()->user();

                return ($proposal->requester_id === $user->id || $user->is_admin)
                    && in_array($proposal->status, [ProposalStatus::Pending, ProposalStatus::Returned], true);
            })
            ->requiresConfirmation()
            ->modalDescription('Phiếu sẽ dừng lại và không thể nộp tiếp. Lịch sử vẫn được giữ.')
            ->action(fn () => $this->run(
                fn (ProposalWorkflow $workflow) => $workflow->cancel($this->proposal(), auth()->user()),
                'Đã hủy phiếu.',
            ));
    }

    private function deleteDraftAction(): Action
    {
        return Action::make('deleteDraft')
            ->label('Xóa nháp')
            ->color('danger')
            ->visible(fn () => auth()->user()->can('delete', $this->proposal()))
            ->requiresConfirmation()
            ->action(function () {
                try {
                    app(ProposalWorkflow::class)->deleteDraft($this->proposal(), auth()->user());
                } catch (ProposalException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    return;
                }

                Notification::make()->success()->title('Đã xóa phiếu nháp.')->send();
                $this->redirect(ProposalResource::getUrl('index'));
            });
    }

    /** Chạy một thao tác của luồng duyệt; lỗi nghiệp vụ hiện ra cho người dùng thay vì trang lỗi. */
    private function run(Closure $operation, string $success): void
    {
        try {
            app()->call($operation);
        } catch (ProposalException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->record->refresh();

            return;
        }

        Notification::make()->success()->title($success)->send();

        // Tải lại cả trang để menu (số phiếu chờ duyệt) và các nút cập nhật theo trạng thái mới
        $this->redirect(ProposalResource::getUrl('view', ['record' => $this->record]));
    }

    /** " thay mặt Y" khi người đang xem sẽ ký bằng quyền được ủy quyền, để họ biết trước khi bấm. */
    private function onBehalfSuffix(): string
    {
        $principal = $this->proposal()->authorityFor(auth()->user());

        return $principal === null || $principal->is(auth()->user()) ? '' : " thay mặt {$principal->name}";
    }

    private function proposal(): Proposal
    {
        return $this->getRecord();
    }
}
