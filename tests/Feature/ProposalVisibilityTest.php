<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Services\ProposalWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsProposals;
use Tests\TestCase;

class ProposalVisibilityTest extends TestCase
{
    use BuildsProposals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seedRules();
    }

    public function test_who_can_see_a_proposal(): void
    {
        $requester = $this->user();
        $colleague = $this->user();
        $project = $this->project($requester, $colleague);
        $otherProject = $this->project();
        $approvers = $this->companyApprovers();
        $ownApprover = $this->approver($this->user(), 2, $project);
        $otherSiteApprover = $this->approver($this->user(), 1, $otherProject);
        $outsider = $this->user();
        $admin = $this->user(['is_admin' => true]);

        $draft = $this->draft($requester, $project, 4_000_000);

        // Nháp: chỉ người lập (và admin)
        $this->assertSeenBy($draft, [$requester, $admin]);
        $this->assertHiddenFrom($draft, [$colleague, $approvers[1], $ownApprover, $outsider]);

        $submitted = app(ProposalWorkflow::class)->submit($draft, $requester);

        // Đã nộp: thêm thành viên dự án, người duyệt chung, người duyệt riêng của chính dự án
        $this->assertSeenBy($submitted, [$requester, $admin, $colleague, $approvers[1], $approvers[4], $ownApprover]);
        $this->assertHiddenFrom($submitted, [$outsider, $otherSiteApprover]);

        // Tài khoản bị khóa không thấy gì nữa
        $colleague->update(['is_active' => false]);
        $this->assertHiddenFrom($submitted, [$colleague->refresh()]);
    }

    public function test_the_awaiting_list_follows_the_current_level(): void
    {
        $requester = $this->user();
        $project = $this->project($requester);
        $approvers = $this->companyApprovers();
        $proposal = app(ProposalWorkflow::class)->submit($this->draft($requester, $project, 4_000_000), $requester);

        $this->assertSame([$proposal->id], Proposal::query()->awaitingDecisionBy($approvers[1])->pluck('id')->all());
        $this->assertSame([], Proposal::query()->awaitingDecisionBy($approvers[2])->pluck('id')->all());

        app(ProposalWorkflow::class)->approve($proposal, $approvers[1]);

        $this->assertSame([], Proposal::query()->awaitingDecisionBy($approvers[1])->pluck('id')->all());
        $this->assertSame([$proposal->id], Proposal::query()->awaitingDecisionBy($approvers[2])->pluck('id')->all());
    }

    private function assertSeenBy(Proposal $proposal, array $users): void
    {
        foreach ($users as $user) {
            $this->assertTrue($user->can('view', $proposal), "{$user->name} lẽ ra phải thấy phiếu");
        }
    }

    private function assertHiddenFrom(Proposal $proposal, array $users): void
    {
        foreach ($users as $user) {
            $this->assertFalse($user->can('view', $proposal), "{$user->name} lẽ ra không được thấy phiếu");
        }
    }
}
