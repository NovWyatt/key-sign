<?php

namespace Tests\Feature;

use App\Filament\Pages\SpendingReportPage;
use App\Models\ApprovalDelegation;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use App\Services\ApprovalDelegations;
use App\Services\ProposalWorkflow;
use App\Services\SpendingReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Concerns\BuildsProposals;
use Tests\TestCase;

class SpendingReportTest extends TestCase
{
    use BuildsProposals, RefreshDatabase;

    private ProposalWorkflow $workflow;

    /** @var array<int, User> */
    private array $approvers;

    private User $an;

    private User $binh;

    private Project $sunrise;

    private Project $green;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seedRules();
        $this->workflow = app(ProposalWorkflow::class);
        $this->approvers = $this->companyApprovers();
        $this->an = $this->user(['name' => 'An']);
        $this->binh = $this->user(['name' => 'Bình']);
        $this->sunrise = $this->project($this->an);
        $this->green = $this->project($this->binh);
    }

    public function test_approved_spending_is_grouped_by_project_and_vietnam_month(): void
    {
        // 23:30 ngày 31/3 giờ Việt Nam là tháng 3; 00:30 ngày 1/4 giờ Việt Nam (vẫn 31/3 theo UTC) là tháng 4
        $this->approvedAt('2026-03-31 16:30:00', $this->an, $this->sunrise, 2_000_000);
        $this->approvedAt('2026-03-31 17:30:00', $this->an, $this->sunrise, 1_500_000, 'purchase');
        $this->approvedAt('2026-04-10 03:00:00', $this->binh, $this->green, 3_000_000);
        $this->approvedAt('2025-12-31 16:59:00', $this->binh, $this->green, 900_000); // 23:59 ngày 31/12/2025 giờ VN: năm trước

        $this->travelTo(Carbon::parse('2026-05-02 02:00:00', 'UTC'));
        $this->workflow->reject($this->submitted($this->binh, $this->green, 2_500_000), $this->approvers[1], 'Chưa cần thiết.');
        $this->submitted($this->an, $this->sunrise, 4_000_000); // đang chờ
        $this->draft($this->an, $this->sunrise, 8_000_000); // nháp: không tính

        $report = app(SpendingReport::class)->build($this->approvers[1], 2026);

        $this->assertSame(['amount' => 6_500_000, 'count' => 3], $report['approved']);
        $this->assertSame(['amount' => 4_000_000, 'count' => 1], $report['pending']);
        $this->assertSame(['count' => 1], $report['rejected']);

        [$first, $second] = $report['rows'];
        $byName = collect($report['rows'])->keyBy('project');
        $sunrise = $byName["{$this->sunrise->code} – {$this->sunrise->name}"];
        $green = $byName["{$this->green->code} – {$this->green->name}"];
        $this->assertSame(2_000_000, $sunrise['months'][3]);
        $this->assertSame(1_500_000, $sunrise['months'][4]);
        $this->assertSame(3_500_000, $sunrise['total']);
        $this->assertSame(2, $sunrise['count']);
        $this->assertSame(3_000_000, $green['months'][4]);
        $this->assertSame([3 => 2_000_000, 4 => 4_500_000], array_filter($report['month_totals']));
        $this->assertNotSame($first['project'], $second['project']);

        $this->assertSame(
            [['label' => 'Sửa chữa', 'amount' => 5_000_000, 'count' => 2], ['label' => 'Mua sắm', 'amount' => 1_500_000, 'count' => 1]],
            $report['categories'],
        );

        $previous = app(SpendingReport::class)->build($this->approvers[1], 2025);
        $this->assertSame(['amount' => 900_000, 'count' => 1], $previous['approved']);
        $this->assertSame([2026, 2025], app(SpendingReport::class)->years($this->approvers[1]));
    }

    public function test_each_person_only_counts_proposals_they_may_see(): void
    {
        $this->approvedAt('2026-03-10 03:00:00', $this->an, $this->sunrise, 2_000_000);
        $this->approvedAt('2026-03-11 03:00:00', $this->binh, $this->green, 3_000_000);
        $report = app(SpendingReport::class);

        // An chỉ thuộc Sunrise; người duyệt chung và admin thấy cả hai dự án
        $this->assertSame(2_000_000, $report->build($this->an, 2026)['approved']['amount']);
        $this->assertSame([$this->sunrise->id], array_keys($report->projects($this->an)));
        $this->assertSame(5_000_000, $report->build($this->approvers[2], 2026)['approved']['amount']);
        $this->assertSame(5_000_000, $report->build($this->user(['is_admin' => true]), 2026)['approved']['amount']);
        $this->assertSame(0, $report->build($this->user(), 2026)['approved']['amount']);

        // Lọc theo dự án
        $this->assertSame(3_000_000, $report->build($this->approvers[2], 2026, $this->green->id)['approved']['amount']);
    }

    public function test_the_excel_file_carries_the_same_numbers(): void
    {
        $this->approvedAt('2026-03-10 03:00:00', $this->an, $this->sunrise, 2_000_000);
        $this->approvedAt('2026-04-11 03:00:00', $this->binh, $this->green, 3_000_000);

        $response = $this->actingAs($this->approvers[1])
            ->get(route('filament.admin.reports.spending.xlsx', ['nam' => 2026]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('bao-cao-chi-tieu-2026.xlsx', $response->headers->get('Content-Disposition'));

        $sheets = $this->readXlsx($response->baseResponse->getFile()->getPathname());

        $this->assertSame(['Theo dự án', 'Theo loại', 'Danh sách phiếu'], array_keys($sheets));
        $total = collect($sheets['Theo dự án'])->first(fn (array $row) => ($row[0] ?? null) === 'Tổng cộng');
        $this->assertSame(2_000_000, $total[3]); // cột T3
        $this->assertSame(3_000_000, $total[4]); // cột T4
        $this->assertSame(5_000_000, $total[13]); // cả năm
        $list = $sheets['Danh sách phiếu'];
        $this->assertCount(3, $list); // dòng tiêu đề + 2 phiếu
        $this->assertSame('10/03/2026', $list[1][1]->format('d/m/Y'));
        $this->assertSame(2_000_000, $list[1][5]);

        // Dự án người tải không được xem: không lộ là có hay không
        $this->actingAs($this->an)
            ->get(route('filament.admin.reports.spending.xlsx', ['nam' => 2026, 'du-an' => $this->green->id]))
            ->assertNotFound();
    }

    public function test_report_page_and_dashboard_cards_render(): void
    {
        $this->approvedAt('2026-03-10 03:00:00', $this->an, $this->sunrise, 2_000_000);
        $this->approvedAt('2026-03-11 03:00:00', $this->binh, $this->green, 3_000_000);
        $this->travelTo(Carbon::parse('2026-03-20 03:00:00', 'UTC'));

        $this->actingAs($this->approvers[2])
            ->get(SpendingReportPage::getUrl())
            ->assertOk()
            ->assertSee($this->sunrise->name)
            ->assertSee('5.000.000');

        Livewire::test(SpendingReportPage::class)
            ->set('project', $this->green->id)
            ->assertSee('3.000.000')
            ->assertDontSee($this->sunrise->name.'</td>', escape: false)
            ->set('project', 999_999) // dự án không tồn tại/không được xem: quay về tất cả
            ->assertSet('project', null);

        // Bảng điều khiển: người duyệt thấy thẻ "Chờ bạn duyệt" và tiền đã duyệt tháng này
        $this->actingAs($this->approvers[2])->get('/')->assertOk()->assertSee('Chờ bạn duyệt')->assertSee('5.000.000');

        // Người đang ký thay thấy thẻ ủy quyền
        $deputy = $this->user(['name' => 'Phó phòng']);
        app(ApprovalDelegations::class)->grant($this->approvers[3], $this->approvers[3], $deputy, ApprovalDelegation::today(), ApprovalDelegation::today());
        $this->actingAs($deputy)->get('/')->assertOk()->assertSee('Bạn đang ký thay')->assertSee($this->approvers[3]->name);
    }

    private function approvedAt(string $utc, User $requester, Project $project, int $amount, string $category = 'repair'): Proposal
    {
        $this->travelTo(Carbon::parse($utc, 'UTC'));
        $proposal = $this->submitted($requester, $project, $amount, $category);
        $proposal = $this->workflow->approve($proposal, $this->approvers[1]);
        $this->assertSame('approved', $proposal->status->value, 'Số tiền mẫu phải chỉ cần 1 cấp duyệt.');

        return $proposal;
    }

    private function submitted(User $requester, Project $project, int $amount, string $category = 'repair'): Proposal
    {
        $draft = $this->draft($requester, $project, $amount);
        $draft->update(['category' => $category]);

        return $this->workflow->submit($draft, $requester);
    }

    /** @return array<string, list<list<mixed>>> tên trang tính => các dòng */
    private function readXlsx(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($path);

        return $sheets;
    }
}
