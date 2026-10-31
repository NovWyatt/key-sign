<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Filament\Resources\ApprovalRules\ApprovalRuleResource;
use App\Filament\Resources\Proposals\Pages\CreateProposal;
use App\Filament\Resources\Proposals\Pages\ViewProposal;
use App\Filament\Resources\Proposals\ProposalResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Proposal;
use App\Models\User;
use App\Services\ProposalWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsProposals;
use Tests\TestCase;

class ProposalPagesTest extends TestCase
{
    use BuildsProposals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Storage::fake(config('key-sign.attachments.disk'));
        $this->seedRules();
    }

    public function test_admin_screens_are_closed_to_everyone_else(): void
    {
        $staff = $this->user();
        $admin = $this->user(['is_admin' => true]);

        $this->actingAs($staff)->get(UserResource::getUrl('index'))->assertForbidden();
        $this->actingAs($staff)->get(ApprovalRuleResource::getUrl('index'))->assertForbidden();
        $this->actingAs($admin)->get(UserResource::getUrl('index'))->assertOk();
        $this->actingAs($admin)->get(ApprovalRuleResource::getUrl('index'))->assertOk();
    }

    public function test_users_who_have_not_set_up_two_factor_are_sent_to_set_it_up(): void
    {
        $user = User::factory()->create(); // chưa cài 2FA

        $this->actingAs($user)->get(ProposalResource::getUrl('index'))->assertRedirect();
    }

    public function test_list_and_detail_pages_render_and_hide_other_peoples_proposals(): void
    {
        $requester = $this->user();
        $outsider = $this->user();
        $this->companyApprovers();
        $proposal = app(ProposalWorkflow::class)->submit($this->draft($requester, $this->project($requester), 4_000_000), $requester);

        $this->actingAs($requester)->get(ProposalResource::getUrl('index'))->assertOk()->assertSee($proposal->code);
        $this->actingAs($requester)->get(ProposalResource::getUrl('view', ['record' => $proposal]))
            ->assertOk()
            ->assertSee('Tiến trình duyệt')
            ->assertSee('Chuỗi băm toàn vẹn');

        // Người ngoài: phiếu không tồn tại với họ (truy vấn đã lọc theo quyền), không lộ cả việc phiếu có hay không
        $this->actingAs($outsider)->get(ProposalResource::getUrl('view', ['record' => $proposal]))->assertNotFound();
    }

    public function test_text_typed_by_users_is_escaped_on_the_detail_page(): void
    {
        $requester = $this->user();
        $draft = $this->draft($requester, $this->project($requester), 1_000_000);
        $draft->update(['description' => "Dòng 1\n<script>alert('xss')</script>"]);

        $this->actingAs($requester)->get(ProposalResource::getUrl('view', ['record' => $draft]))
            ->assertOk()
            ->assertDontSee("<script>alert('xss')</script>", escape: false)
            ->assertSee('Dòng 1<br />', escape: false);
    }

    public function test_creating_a_proposal_with_its_quotation_from_the_form(): void
    {
        $requester = $this->user();
        $project = $this->project($requester);
        $this->actingAs($requester);

        Livewire::test(CreateProposal::class)
            ->fillForm([
                'project_id' => $project->id,
                'category' => 'purchase',
                'title' => 'Mua 2 bình chữa cháy CO2',
                'amount' => '2500000',
                'description' => 'Thay bình hết hạn ở sảnh tầng 1.',
                'quotation_files' => [UploadedFile::fake()->createWithContent('bao-gia.pdf', $this->minimalPdf())],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $proposal = Proposal::query()->latest('id')->firstOrFail();
        $this->assertSame(2_500_000, $proposal->amount);
        $this->assertSame($requester->id, $proposal->requester_id);
        $this->assertSame(ProposalStatus::Draft, $proposal->status);
        $this->assertSame(['bao-gia.pdf'], $proposal->quotations()->pluck('original_name')->all());
    }

    public function test_cannot_create_a_proposal_for_a_project_you_do_not_belong_to(): void
    {
        $requester = $this->user();
        $this->project($requester);
        $foreignProject = $this->project();
        $this->actingAs($requester);

        Livewire::test(CreateProposal::class)
            ->fillForm([
                'project_id' => $foreignProject->id,
                'category' => 'purchase',
                'title' => 'Thử lập phiếu cho dự án khác',
                'amount' => '1000000',
                'description' => 'Không được phép.',
                'quotation_files' => [UploadedFile::fake()->createWithContent('bao-gia.pdf', $this->minimalPdf())],
            ])
            ->call('create')
            ->assertHasFormErrors(['project_id']);

        $this->assertSame(0, Proposal::query()->count());
    }

    public function test_submitting_and_signing_from_the_detail_page(): void
    {
        $requester = $this->user();
        $approvers = $this->companyApprovers();
        $draft = $this->draft($requester, $this->project($requester), 4_000_000);

        $this->actingAs($requester);
        Livewire::test(ViewProposal::class, ['record' => $draft->getRouteKey()])
            ->assertActionVisible('submit')
            ->assertActionHidden('approve')
            ->callAction('submit')
            ->assertNotified('Đã nộp phiếu, đang chờ cấp 1 duyệt.');
        $this->assertSame(ProposalStatus::Pending, $draft->refresh()->status);

        $this->actingAs($approvers[1]);
        $page = Livewire::test(ViewProposal::class, ['record' => $draft->getRouteKey()])
            ->assertActionVisible('approve')
            ->assertActionHidden('submit');

        // Sai mã: không ghi gì, hộp thoại vẫn mở để nhập lại
        $page->callAction('approve', data: ['code' => $this->wrongOtp($approvers[1])])
            ->assertNotified('Mã xác thực không đúng hoặc đã được dùng')
            ->assertActionHalted('approve');
        $this->assertSame(1, $draft->refresh()->current_level);

        // Nhập lại mã đúng ngay trong hộp thoại đang mở
        $page->setActionData(['code' => $this->otp($approvers[1]), 'comment' => 'Đồng ý'])
            ->callMountedAction()
            ->assertNotified('Đã ký duyệt.');

        $draft->refresh();
        $this->assertSame(2, $draft->current_level);
        $this->assertSame('totp', $draft->approvals()->get()->last()->snapshot['signed_with']);
    }

    private function wrongOtp($user): string
    {
        $right = $this->otp($user);

        return str_pad((string) (((int) $right + 1) % 1_000_000), 6, '0', STR_PAD_LEFT);
    }
}
