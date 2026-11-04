<?php

namespace App\Filament\Pages;

use App\Services\SpendingReport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/** Chi tiêu đã duyệt theo dự án và tháng; mỗi người chỉ thấy số liệu từ những phiếu mình được xem. */
class SpendingReportPage extends Page
{
    protected string $view = 'filament.pages.spending-report';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Báo cáo chi tiêu';

    protected static ?string $title = 'Báo cáo chi tiêu';

    protected static ?string $slug = 'bao-cao-chi-tieu';

    #[Url(as: 'nam')]
    public ?int $year = null;

    #[Url(as: 'du-an')]
    public ?int $project = null;

    public function mount(): void
    {
        $this->normalizeFilters();
    }

    /** Giá trị lạ trên đường dẫn (năm ngoài khoảng, dự án không được xem) quay về mặc định thay vì báo lỗi. */
    public function updated(): void
    {
        $this->normalizeFilters();
    }

    public function getSubheading(): ?string
    {
        return 'Tính các phiếu đã duyệt xong, theo tháng duyệt (giờ Việt Nam). Chỉ gồm những phiếu bạn được xem.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Xuất Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(fn () => route('filament.admin.reports.spending.xlsx', array_filter(['nam' => $this->year, 'du-an' => $this->project]))),
        ];
    }

    protected function getViewData(): array
    {
        $report = app(SpendingReport::class);
        $user = auth()->user();

        return [
            'report' => $report->build($user, $this->year, $this->project),
            'years' => $report->years($user),
            'projects' => $report->projects($user),
        ];
    }

    private function normalizeFilters(): void
    {
        if ($this->year === null || $this->year < 2000 || $this->year > 2100) {
            $this->year = (int) now('Asia/Ho_Chi_Minh')->year;
        }

        if ($this->project !== null && ! array_key_exists($this->project, app(SpendingReport::class)->projects(auth()->user()))) {
            $this->project = null;
        }
    }
}
