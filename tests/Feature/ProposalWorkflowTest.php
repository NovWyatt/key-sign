<?php

namespace Tests\Feature;

use App\Enums\ApprovalAction;
use App\Enums\ProposalStatus;
use App\Exceptions\ProposalException;
use App\Models\Approver;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Notifications\ProposalMailNotification;
use App\Services\ApprovalLog;
use App\Services\ProposalWorkflow;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsProposals;
use Tests\TestCase;

class ProposalWorkflowTest extends TestCase
{
    use BuildsProposals, RefreshDatabase;

    private ProposalWorkflow $workflow;

    private User $requester;

    private Project $project;

    /** @var array<int, User> */
    private array $approvers;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seedRules();
        $this->workflow = app(ProposalWorkflow::class);
        $this->requester = $this->user(['name' => 'Người lập phiếu']);
        $this->project = $this->project($this->requester);
        $this->approvers = $this->companyApprovers();
    }

    public function test_submitting_snapshots_the_chain_and_notifies_level_one(): void
    {
        $proposal = $this->submit(4_000_000);

        $this->assertSame(ProposalStatus::Pending, $proposal->status);
        $this->assertSame(2, $proposal->required_levels);
        $this->assertSame(1, $proposal->current_level);
        $this->assertSame(1, $proposal->round);
        $this->assertMatchesRegularExpression('/^DX-\d{4}-0001$/', $proposal->code);
        $this->assertSame([ApprovalAction::Submitted], $proposal->approvals()->get()->pluck('action')->all());

        Notification::assertSentTo($this->approvers[1], ProposalMailNotification::class);
        Notification::assertNotSentTo($this->approvers[2], ProposalMailNotification::class);
    }

    public function test_a_twelve_million_proposal_goes_through_all_four_levels_in_order(): void
    {
        $proposal = $this->submit(12_000_000);

        foreach ([1, 2, 3] as $level) {
            $proposal = $this->workflow->approve($proposal, $this->approvers[$level]);
            $this->assertSame(ProposalStatus::Pending, $proposal->status);
            $this->assertSame($level + 1, $proposal->current_level);
        }
        $proposal = $this->workflow->approve($proposal, $this->approvers[4]);

        $this->assertSame(ProposalStatus::Approved, $proposal->status);
        $this->assertNull($proposal->current_level);
        $this->assertNotNull($proposal->decided_at);
        $this->assertSame(5, $proposal->approvals()->count());
        $this->assertTrue(app(ApprovalLog::class)->verify($proposal)['ok']);
        Notification::assertSentTo($this->requester, ProposalMailNotification::class);
    }

    public function test_exactly_three_million_is_finished_by_level_one_alone(): void
    {
        $proposal = $this->workflow->approve($this->submit(3_000_000), $this->approvers[1]);

        $this->assertSame(1, $proposal->required_levels);
        $this->assertSame(ProposalStatus::Approved, $proposal->status);
    }

    public function test_only_the_approver_of_the_current_level_can_decide(): void
    {
        $proposal = $this->submit(7_000_000);
        $outsider = $this->user();

        $this->assertRefused(fn () => $this->workflow->approve($proposal, $this->approvers[2]), 'không phải người duyệt cấp 1');
        $this->assertRefused(fn () => $this->workflow->approve($proposal, $outsider), 'không phải người duyệt cấp 1');
        $this->assertSame(1, $proposal->refresh()->current_level);
    }

    public function test_the_requester_cannot_approve_their_own_proposal(): void
    {
        $this->approver($this->requester, 1);
        $proposal = $this->submit(1_000_000);

        $this->assertRefused(fn () => $this->workflow->approve($proposal, $this->requester), 'không được tự duyệt');
        $this->assertFalse(Proposal::query()->awaitingDecisionBy($this->requester)->exists());
    }

    public function test_one_person_cannot_approve_two_levels_of_the_same_round(): void
    {
        $both = $this->approver($this->approver($this->user(), 1), 2);
        $proposal = $this->workflow->approve($this->submit(4_000_000), $both);

        $this->assertRefused(fn () => $this->workflow->approve($proposal, $both), 'Mỗi cấp phải do một người khác duyệt');
        $this->assertSame(ProposalStatus::Approved, $this->workflow->approve($proposal, $this->approvers[2])->status);
    }

    public function test_project_specific_approvers_replace_the_company_list_at_that_level(): void
    {
        $siteManager = $this->approver($this->user(['name' => 'Trưởng BQL']), 1, $this->project);
        $proposal = $this->submit(4_000_000);

        $this->assertTrue($proposal->canBeDecidedBy($siteManager));
        $this->assertFalse($proposal->canBeDecidedBy($this->approvers[1]));
        $this->assertRefused(fn () => $this->workflow->approve($proposal, $this->approvers[1]), 'không phải người duyệt cấp 1');

        $proposal = $this->workflow->approve($proposal, $siteManager);
        $this->assertTrue($proposal->canBeDecidedBy($this->approvers[2])); // cấp 2 vẫn dùng danh sách chung
    }

    public function test_rejecting_needs_a_reason_and_ends_the_chain(): void
    {
        $proposal = $this->submit(4_000_000);

        $this->assertRefused(fn () => $this->workflow->reject($proposal, $this->approvers[1], '  '), 'lý do');

        $proposal = $this->workflow->reject($proposal, $this->approvers[1], 'Giá cao hơn thị trường');
        $this->assertSame(ProposalStatus::Rejected, $proposal->status);
        $this->assertNull($proposal->current_level);
        $this->assertRefused(fn () => $this->workflow->approve($proposal, $this->approvers[1]), 'không còn ở trạng thái chờ duyệt');
        Notification::assertSentTo($this->requester, ProposalMailNotification::class);
    }

    public function test_a_returned_proposal_is_resubmitted_from_level_one_with_its_new_amount(): void
    {
        $proposal = $this->workflow->approve($this->submit(4_000_000), $this->approvers[1]);
        $proposal = $this->workflow->returnForRevision($proposal, $this->approvers[2], 'Cần thêm báo giá thứ hai');
        $this->assertSame(ProposalStatus::Returned, $proposal->status);

        $proposal->update(['amount' => 12_000_000]); // được sửa vì đang bị trả về
        $resubmitted = $this->workflow->submit($proposal, $this->requester);

        $this->assertSame(2, $resubmitted->round);
        $this->assertSame(4, $resubmitted->required_levels);
        $this->assertSame(1, $resubmitted->current_level);
        $this->assertSame($proposal->code, $resubmitted->code);
        // Cấp 1 đã duyệt ở lượt trước vẫn phải duyệt lại ở lượt mới
        $this->assertTrue($resubmitted->canBeDecidedBy($this->approvers[1]));
        $this->assertSame(2, $this->workflow->approve($resubmitted, $this->approvers[1])->current_level);
    }

    public function test_content_and_files_are_locked_once_submitted(): void
    {
        $proposal = $this->submit(4_000_000);

        $this->assertRefused(fn () => $proposal->update(['amount' => 100]), 'không thể sửa nội dung');
        $this->assertRefused(fn () => $this->quotation($proposal, $this->requester), 'không thể thêm hoặc xóa file');
        $this->assertRefused(fn () => $proposal->attachments()->first()->delete(), 'không thể thêm hoặc xóa file');
        $this->assertSame(4_000_000, $proposal->refresh()->amount);
    }

    public function test_submitting_needs_a_quotation_and_someone_at_every_required_level(): void
    {
        $withoutQuotation = $this->draft($this->requester, $this->project, 1_000_000, withQuotation: false);
        $this->assertRefused(fn () => $this->workflow->submit($withoutQuotation, $this->requester), 'file báo giá');

        Approver::query()->where('level', 3)->delete();
        $needsLevelThree = $this->draft($this->requester, $this->project, 7_000_000);
        $this->assertRefused(fn () => $this->workflow->submit($needsLevelThree, $this->requester), 'cấp 3');
        $this->assertSame(ProposalStatus::Draft, $needsLevelThree->refresh()->status);
    }

    public function test_only_the_requester_can_submit_and_cancel(): void
    {
        $colleague = $this->user();
        $this->project->members()->attach($colleague);
        $draft = $this->draft($this->requester, $this->project, 1_000_000);

        $this->assertRefused(fn () => $this->workflow->submit($draft, $colleague), 'Chỉ người lập phiếu');

        $proposal = $this->workflow->submit($draft, $this->requester);
        $this->assertRefused(fn () => $this->workflow->cancel($proposal, $colleague), 'Chỉ người lập phiếu');

        $proposal = $this->workflow->cancel($proposal, $this->requester);
        $this->assertSame(ProposalStatus::Cancelled, $proposal->status);
        $this->assertRefused(fn () => $this->workflow->approve($proposal, $this->approvers[1]), 'không còn ở trạng thái chờ duyệt');
    }

    public function test_proposal_codes_run_in_sequence(): void
    {
        $first = $this->submit(1_000_000);
        $second = $this->submit(2_000_000);

        $this->assertSame((int) substr($first->code, -4) + 1, (int) substr($second->code, -4));
    }

    public function test_the_database_refuses_to_change_or_delete_approval_log_rows(): void
    {
        $this->submit(1_000_000);

        // Mỗi câu lệnh lỗi chạy trong savepoint riêng để transaction của test không bị hỏng
        foreach (['update proposal_approvals set comment = ?' => ['sửa lén'], 'delete from proposal_approvals' => []] as $sql => $bindings) {
            try {
                DB::transaction(fn () => DB::statement($sql, $bindings));
                $this->fail("Database lẽ ra phải chặn: {$sql}");
            } catch (QueryException $e) {
                $this->assertStringContainsString('chỉ ghi thêm', $e->getMessage());
            }
        }

        $this->assertSame(1, DB::table('proposal_approvals')->count());
    }

    public function test_tampering_with_the_log_is_detected(): void
    {
        $proposal = $this->workflow->approve($this->submit(4_000_000), $this->approvers[1]);
        $approval = $proposal->approvals()->where('action', ApprovalAction::Approved->value)->first();

        // Giả lập kẻ có quyền chủ bảng tắt trigger rồi sửa ghi chú của người duyệt
        DB::statement('alter table proposal_approvals disable trigger proposal_approvals_no_update_delete');
        DB::table('proposal_approvals')->where('id', $approval->id)->update(['comment' => 'Đồng ý (sửa lén)']);
        DB::statement('alter table proposal_approvals enable trigger proposal_approvals_no_update_delete');

        $result = app(ApprovalLog::class)->verify($proposal);
        $this->assertFalse($result['ok']);
        $this->assertSame($approval->id, $result['broken_at']);

        $this->artisan('approvals:verify')->assertFailed();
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
}
