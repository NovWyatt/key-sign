<?php

namespace Tests\Feature;

use App\Enums\ApprovalAction;
use App\Filament\Resources\Proposals\Pages\ViewProposal;
use App\Models\Proposal;
use App\Services\ProposalPdf;
use App\Services\ProposalWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\BuildsProposals;
use Tests\TestCase;

class ProposalPdfTest extends TestCase
{
    use BuildsProposals, RefreshDatabase;

    private ProposalWorkflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seedRules();
        $this->workflow = app(ProposalWorkflow::class);
    }

    public function test_people_who_can_see_a_submitted_proposal_can_print_it(): void
    {
        [$proposal, $requester] = $this->halfApproved();

        $response = $this->actingAs($requester)->get(route('filament.admin.proposals.pdf', $proposal))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString("{$proposal->code}.pdf", $response->headers->get('Content-Disposition'));

        $this->actingAs($this->user())->get(route('filament.admin.proposals.pdf', $proposal))->assertForbidden();
    }

    public function test_drafts_have_nothing_to_print(): void
    {
        $requester = $this->user();
        $draft = $this->draft($requester, $this->project($requester), 1_000_000);

        $this->actingAs($requester)->get(route('filament.admin.proposals.pdf', $draft))->assertNotFound();

        $this->actingAs($requester);
        Livewire::test(ViewProposal::class, ['record' => $draft->getRouteKey()])->assertActionHidden('pdf');
    }

    public function test_the_print_shows_what_was_signed_and_a_qr_pointing_to_the_check_page(): void
    {
        [$proposal, $requester, $approvers] = $this->halfApproved();
        $hash = $proposal->approvals()->reorder('id', 'desc')->value('hash');

        $html = app(ProposalPdf::class)->html($proposal, $requester);

        $this->assertStringContainsString('Bốn triệu đồng', $html);
        $this->assertStringContainsString('Đang chờ cấp 2/2 duyệt', $html);
        $this->assertStringContainsString($approvers[1]->name, $html);
        $this->assertStringContainsString('Đồng ý, làm trong tuần', $html);
        $this->assertStringContainsString(route('proposals.verify', $hash), $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);

        $this->actingAs($requester);
        Livewire::test(ViewProposal::class, ['record' => $proposal->getRouteKey()])->assertActionVisible('pdf');
    }

    public function test_text_typed_by_users_is_escaped_in_the_print(): void
    {
        $requester = $this->user();
        $this->companyApprovers();
        $draft = $this->draft($requester, $this->project($requester), 1_000_000);
        $draft->update(['description' => '<img src="http://example.com/x.png">']);
        $proposal = $this->workflow->submit($draft, $requester);

        $html = app(ProposalPdf::class)->html($proposal, $requester);

        $this->assertStringNotContainsString('<img src="http://example.com', $html);
        $this->assertStringContainsString('&lt;img src=&quot;http://example.com/x.png&quot;&gt;', $html);
    }

    public function test_check_page_confirms_the_latest_print_without_logging_in(): void
    {
        [$proposal] = $this->halfApproved();
        $hash = $proposal->approvals()->reorder('id', 'desc')->value('hash');

        $this->get(route('proposals.verify', $hash))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Bản in khớp với hệ thống')
            ->assertSee($proposal->code)
            ->assertSee('Bốn triệu đồng')
            ->assertDontSee('đã cũ');
    }

    public function test_check_page_flags_prints_made_before_later_decisions(): void
    {
        [$proposal, , $approvers] = $this->halfApproved();
        $oldHash = $proposal->approvals()->reorder('id', 'desc')->value('hash');
        $this->workflow->approve($proposal->refresh(), $approvers[2]);

        $this->get(route('proposals.verify', $oldHash))
            ->assertOk()
            ->assertSee('Bản in khớp với hệ thống nhưng đã cũ')
            ->assertSee('Trạng thái lúc in')
            ->assertSee('Đang chờ cấp 2/2 duyệt')
            ->assertSee('Hiện tại: Đã duyệt đủ 2/2 cấp');
    }

    public function test_check_page_warns_when_the_log_was_tampered_with(): void
    {
        [$proposal] = $this->halfApproved();
        $hash = $proposal->approvals()->reorder('id', 'desc')->value('hash');

        DB::statement('alter table proposal_approvals disable trigger proposal_approvals_no_update_delete');
        DB::table('proposal_approvals')->where('proposal_id', $proposal->id)
            ->where('action', ApprovalAction::Approved->value)->update(['comment' => 'Sửa lén']);
        DB::statement('alter table proposal_approvals enable trigger proposal_approvals_no_update_delete');

        $this->get(route('proposals.verify', $hash))->assertOk()->assertSee('có dấu hiệu bị sửa');
    }

    public function test_unknown_or_malformed_codes_are_not_found(): void
    {
        $this->get(route('proposals.verify', str_repeat('ab', 32)))->assertNotFound()->assertSee('Không tìm thấy bản in');
        $this->get('/kiem-tra/khong-phai-ma-bam')->assertNotFound();
    }

    /** Phiếu 4 triệu (2 cấp), cấp 1 đã ký. @return array{0: Proposal, 1: \App\Models\User, 2: array<int, \App\Models\User>} */
    private function halfApproved(): array
    {
        $requester = $this->user();
        $approvers = $this->companyApprovers();
        $draft = $this->draft($requester, $this->project($requester), 4_000_000);
        $proposal = $this->workflow->approve($this->workflow->submit($draft, $requester), $approvers[1], 'Đồng ý, làm trong tuần', 'totp');

        return [$proposal, $requester, $approvers];
    }
}
