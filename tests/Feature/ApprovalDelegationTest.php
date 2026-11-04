<?php

namespace Tests\Feature;

use App\Exceptions\DelegationException;
use App\Exceptions\ProposalException;
use App\Filament\Resources\ApprovalDelegations\ApprovalDelegationResource;
use App\Filament\Resources\ApprovalDelegations\Pages\CreateApprovalDelegation;
use App\Filament\Resources\ApprovalDelegations\Pages\ListApprovalDelegations;
use App\Filament\Resources\Proposals\Pages\ViewProposal;
use App\Models\ApprovalDelegation;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\ProposalMailNotification;
use App\Services\ApprovalDelegations;
use App\Services\ApprovalLog;
use App\Services\ProposalWorkflow;
use App\Support\ProposalDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\BuildsProposals;
use Tests\TestCase;

class ApprovalDelegationTest extends TestCase
{
    use BuildsProposals, RefreshDatabase;

    private ProposalWorkflow $workflow;

    private ApprovalDelegations $delegations;

    private User $requester;

    private Project $project;

    /** @var array<int, User> */
    private array $approvers;

    /** Người không giữ cấp duyệt nào, chỉ ký được nhờ ủy quyền. */
    private User $deputy;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seedRules();
        $this->workflow = app(ProposalWorkflow::class);
        $this->delegations = app(ApprovalDelegations::class);
        $this->requester = $this->user(['name' => 'Người lập phiếu']);
        $this->project = $this->project($this->requester);
        $this->approvers = $this->companyApprovers();
        $this->deputy = $this->user(['name' => 'Phó phòng', 'position' => 'Phó phòng Kỹ thuật']);
    }

    public function test_the_deputy_signs_on_behalf_of_an_absent_approver_and_the_log_says_so(): void
    {
        $this->grant($this->approvers[1], $this->deputy);
        $proposal = $this->submit(4_000_000);

        $this->assertTrue($proposal->canBeDecidedBy($this->deputy));
        $this->assertTrue($proposal->authorityFor($this->deputy)->is($this->approvers[1]));
        $this->assertTrue(Proposal::query()->awaitingDecisionBy($this->deputy)->whereKey($proposal->id)->exists());

        $proposal = $this->workflow->approve($proposal, $this->deputy, 'Đồng ý thay anh cấp 1', 'totp');

        $entry = $proposal->approvals()->get()->last();
        $this->assertSame($this->deputy->id, $entry->actor_id);
        $this->assertSame($this->approvers[1]->id, $entry->onBehalfOf()['id']);
        $this->assertSame('Phó phòng (thay mặt Người duyệt cấp 1)', $entry->signerLabel());
        $this->assertSame(2, $proposal->current_level);
        $this->assertTrue(app(ApprovalLog::class)->verify($proposal)['ok']);

        $step = ProposalDocument::asOf($entry)['steps'][0];
        $this->assertSame('Phó phòng', $step['name']);
        $this->assertSame('Người duyệt cấp 1', $step['on_behalf_of']);
    }

    public function test_the_absent_approver_can_still_sign_and_signing_for_oneself_is_not_marked(): void
    {
        $this->grant($this->approvers[1], $this->deputy);
        $proposal = $this->workflow->approve($this->submit(2_000_000), $this->approvers[1]);

        $this->assertNull($proposal->approvals()->get()->last()->onBehalfOf());
    }

    public function test_no_authority_before_the_start_after_the_end_or_once_revoked(): void
    {
        $proposal = $this->submit(2_000_000);

        $upcoming = $this->grant($this->approvers[1], $this->deputy, from: now('Asia/Ho_Chi_Minh')->addDay(), days: 2);
        $this->assertFalse($proposal->canBeDecidedBy($this->deputy));

        $this->travel(1)->days();
        $this->assertTrue($proposal->canBeDecidedBy($this->deputy));

        $this->travel(2)->days(); // qua ngày kết thúc
        $this->assertFalse($proposal->canBeDecidedBy($this->deputy));
        $this->assertSame('ended', $upcoming->refresh()->state());

        $this->travelBack();
        $active = $this->grant($this->approvers[1], $this->deputy, days: 1); // chỉ hôm nay: không chạm khoảng ủy quyền sắp tới
        $this->assertTrue($proposal->canBeDecidedBy($this->deputy));
        $this->delegations->revoke($active, $this->deputy); // người được ủy quyền tự từ chối nhận
        $this->assertFalse($proposal->canBeDecidedBy($this->deputy));
        $this->assertRefused(fn () => $this->workflow->approve($proposal, $this->deputy), 'không phải người duyệt cấp 1');
    }

    public function test_a_locked_delegator_passes_on_nothing(): void
    {
        $this->grant($this->approvers[1], $this->deputy);
        $proposal = $this->submit(2_000_000);

        $this->approvers[1]->update(['is_active' => false]);

        $this->assertFalse($proposal->canBeDecidedBy($this->deputy));
    }

    public function test_authority_received_cannot_be_passed_on_again(): void
    {
        // Cấp 2 ủy quyền cho người khác, đồng thời đang ký thay cấp 1: người thứ ba không nhận được quyền cấp 1
        $this->grant($this->approvers[1], $this->approvers[2]);
        $this->grant($this->approvers[2], $this->deputy);
        $proposal = $this->submit(2_000_000);

        $this->assertFalse($proposal->canBeDecidedBy($this->deputy));
        $this->assertTrue($proposal->canBeDecidedBy($this->approvers[2]));
    }

    public function test_the_requester_cannot_approve_their_own_proposal_through_a_deputy(): void
    {
        // Dự án giao riêng cấp 1 cho chính người lập; người lập vắng và ủy quyền cho phó phòng
        $this->approver($this->requester, 1, $this->project);
        $this->grant($this->requester, $this->deputy);
        $proposal = $this->submit(2_000_000);

        $this->assertFalse($proposal->canBeDecidedBy($this->deputy));
        $this->assertRefused(fn () => $this->workflow->approve($proposal, $this->deputy), 'không phải người duyệt cấp 1');
    }

    public function test_one_persons_authority_counts_once_per_round_whoever_uses_it(): void
    {
        // Dự án riêng: cấp 1 là Phương; cấp 2 là Phương hoặc Quân. Phương vắng, phó phòng ký thay.
        $phuong = $this->approver($this->user(['name' => 'Phương']), 1, $this->project);
        $this->approver($phuong, 2, $this->project);
        $quan = $this->approver($this->user(['name' => 'Quân']), 2, $this->project);
        $this->grant($phuong, $this->deputy);

        $proposal = $this->workflow->approve($this->submit(4_000_000), $this->deputy);

        // Quyền của Phương đã dùng ở cấp 1: cả Phương lẫn người ký thay đều không duyệt cấp 2 được nữa
        $this->assertNull($proposal->authorityFor($phuong));
        $this->assertRefused(fn () => $this->workflow->approve($proposal, $phuong), 'đã duyệt một cấp trước');
        $this->assertRefused(fn () => $this->workflow->approve($proposal, $this->deputy), 'đã duyệt một cấp trước');

        $proposal = $this->workflow->approve($proposal, $quan);
        $this->assertSame('approved', $proposal->status->value);
    }

    public function test_someone_who_signed_a_level_cannot_sign_the_next_one_for_someone_else(): void
    {
        $this->grant($this->approvers[2], $this->approvers[1]);
        $proposal = $this->workflow->approve($this->submit(4_000_000), $this->approvers[1]);

        $this->assertTrue($proposal->canBeDecidedBy($this->approvers[1]));
        $this->assertRefused(fn () => $this->workflow->approve($proposal, $this->approvers[1]), 'Bạn đã duyệt một cấp trước');
    }

    public function test_the_deputy_is_told_about_proposals_waiting_for_the_absent_approver(): void
    {
        $this->grant($this->approvers[1], $this->deputy);
        $this->assertMailed($this->deputy, 'Bạn được ủy quyền ký thay Người duyệt cấp 1');

        $this->submit(2_000_000);

        $this->assertMailed($this->approvers[1], 'chờ bạn duyệt (cấp 1)');
        $this->assertMailed($this->deputy, 'chờ bạn duyệt thay (cấp 1)');
    }

    public function test_the_deputy_keeps_seeing_what_they_signed_after_the_delegation_ends(): void
    {
        $delegation = $this->grant($this->approvers[1], $this->deputy);
        $signed = $this->workflow->approve($this->submit(4_000_000), $this->deputy);
        $other = $this->submit(1_000_000);

        $this->assertTrue($this->deputy->can('view', $other));

        $this->delegations->revoke($delegation, $this->approvers[1]);

        $this->assertTrue($this->deputy->can('view', $signed));
        $this->assertFalse($this->deputy->can('view', $other));
    }

    public function test_granting_rules(): void
    {
        $today = now('Asia/Ho_Chi_Minh');
        $outsider = $this->user();
        $admin = $this->user(['is_admin' => true]);

        $this->assertDelegationRefused(fn () => $this->grant($this->approvers[1], $this->approvers[1]), 'chính mình');
        $this->assertDelegationRefused(fn () => $this->grant($this->approvers[1], $this->deputy, from: $today->clone()->subDay()), 'quá khứ');
        $this->assertDelegationRefused(fn () => $this->grant($this->approvers[1], $this->deputy, days: ApprovalDelegations::MAX_DAYS + 1), 'tối đa');
        $this->assertDelegationRefused(fn () => $this->grant($outsider, $this->deputy), 'chưa được giao cấp duyệt');
        $this->assertDelegationRefused(
            fn () => $this->delegations->grant($this->approvers[2], $this->approvers[1], $this->deputy, $today, $today),
            'Chỉ quản trị viên',
        );

        $this->grant($this->approvers[1], $this->deputy, days: 5);
        $this->assertDelegationRefused(fn () => $this->grant($this->approvers[1], $outsider, from: $today->clone()->addDays(4)), 'trùng khoảng ngày');
        $this->assertDelegationRefused(fn () => $this->grant($this->approvers[2], $this->approvers[1]), 'cũng đang ủy quyền vắng');

        // Sau khi thu hồi thì tạo lại được; quản trị viên tạo hộ được
        $this->delegations->revoke(ApprovalDelegation::query()->firstOrFail(), $admin);
        $made = $this->delegations->grant($admin, $this->approvers[1], $outsider, $today, $today);
        $this->assertSame($admin->id, $made->created_by);
        $this->assertMailed($this->approvers[1], 'được ủy quyền ký thay bạn');
    }

    public function test_only_the_parties_or_an_admin_can_revoke(): void
    {
        $delegation = $this->grant($this->approvers[1], $this->deputy);

        $this->assertFalse($this->approvers[2]->can('revoke', $delegation));
        $this->assertDelegationRefused(fn () => $this->delegations->revoke($delegation, $this->approvers[2]), 'không có quyền');

        $this->assertTrue($this->approvers[1]->can('revoke', $delegation));
        $this->delegations->revoke($delegation, $this->approvers[1]);
        $this->assertSame('revoked', $delegation->refresh()->state());
        $this->assertFalse($this->approvers[1]->can('revoke', $delegation));
        $this->assertMailed($this->deputy, 'Đã thu hồi ủy quyền');
    }

    public function test_delegation_screen_creates_lists_and_revokes(): void
    {
        $other = $this->grant($this->approvers[3], $this->approvers[4]);

        $this->actingAs($this->requester)->get(ApprovalDelegationResource::getUrl('index'))->assertForbidden();

        $this->actingAs($this->approvers[1]);
        $this->get(ApprovalDelegationResource::getUrl('index'))->assertOk()->assertDontSee($this->approvers[4]->name);

        Livewire::test(CreateApprovalDelegation::class)
            ->assertFormFieldHidden('delegator_id')
            ->fillForm([
                'delegate_id' => $this->deputy->id,
                'starts_on' => ApprovalDelegation::today(),
                'ends_on' => now('Asia/Ho_Chi_Minh')->addDays(6)->toDateString(),
                'reason' => 'Nghỉ phép',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $mine = ApprovalDelegation::query()->where('delegator_id', $this->approvers[1]->id)->firstOrFail();
        $this->assertSame($this->deputy->id, $mine->delegate_id);
        $this->assertSame('Nghỉ phép', $mine->reason);

        Livewire::test(ListApprovalDelegations::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other])
            ->callTableAction('revoke', $mine)
            ->assertNotified('Đã thu hồi ủy quyền.');
        $this->assertSame('revoked', $mine->refresh()->state());

        // Người ký thay vào được màn hình (để xem và từ chối nhận) dù không giữ cấp duyệt nào
        $this->actingAs($this->deputy)->get(ApprovalDelegationResource::getUrl('index'))->assertOk();
    }

    public function test_the_signing_dialog_tells_the_deputy_whom_they_sign_for(): void
    {
        $this->grant($this->approvers[1], $this->deputy);
        $proposal = $this->submit(2_000_000);

        $this->actingAs($this->deputy);
        Livewire::test(ViewProposal::class, ['record' => $proposal->getRouteKey()])
            ->assertActionVisible('approve')
            ->mountAction('approve')
            ->assertMountedActionModalSee('Ký duyệt cấp 1 thay mặt Người duyệt cấp 1')
            ->setActionData(['code' => $this->otp($this->deputy)])
            ->callMountedAction()
            ->assertNotified('Đã ký duyệt.');

        $this->assertSame($this->approvers[1]->id, $proposal->approvals()->get()->last()->onBehalfOf()['id']);
    }

    private function grant(User $delegator, User $delegate, $from = null, int $days = 3): ApprovalDelegation
    {
        $from ??= now('Asia/Ho_Chi_Minh');

        return $this->delegations->grant($delegator, $delegator, $delegate, $from->clone(), $from->clone()->addDays($days - 1));
    }

    private function submit(int $amount): Proposal
    {
        return $this->workflow->submit($this->draft($this->requester, $this->project, $amount), $this->requester);
    }

    private function assertRefused(callable $action, string $expectedMessage): void
    {
        try {
            $action();
        } catch (ProposalException $e) {
            $this->assertStringContainsString($expectedMessage, $e->getMessage());

            return;
        }

        $this->fail("Thao tác lẽ ra phải bị từ chối ({$expectedMessage}).");
    }

    private function assertMailed(User $to, string $titlePart): void
    {
        Notification::assertSentTo($to, ProposalMailNotification::class,
            fn (ProposalMailNotification $n) => str_contains($n->toMail($to)->subject, $titlePart));
    }

    private function assertDelegationRefused(callable $action, string $expectedMessage): void
    {
        try {
            $action();
        } catch (DelegationException $e) {
            $this->assertStringContainsString($expectedMessage, $e->getMessage());

            return;
        }

        $this->fail("Ủy quyền lẽ ra phải bị từ chối ({$expectedMessage}).");
    }
}
