<?php

namespace App\Services;

use App\Enums\ProposalCategory;
use App\Enums\ProposalStatus;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;

/**
 * Tổng hợp chi tiêu đã duyệt theo dự án và tháng. Chỉ tính trên những phiếu người xem được
 * phép thấy (Proposal::visibleTo), nên trưởng BQL chỉ thấy số của dự án mình. Tháng tính theo
 * ngày duyệt xong (decided_at) theo giờ Việt Nam: phiếu duyệt lúc 23h ngày 31 vẫn thuộc tháng đó.
 */
final class SpendingReport
{
    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

    /**
     * @return array{
     *     year: int,
     *     project_id: ?int,
     *     approved: array{amount: int, count: int},
     *     pending: array{amount: int, count: int},
     *     rejected: array{count: int},
     *     rows: list<array{project: string, months: array<int, int>, total: int, count: int}>,
     *     month_totals: array<int, int>,
     *     categories: list<array{label: string, amount: int, count: int}>
     * }
     */
    public function build(User $viewer, int $year, ?int $projectId = null): array
    {
        $decidedInYear = fn (ProposalStatus $status) => $this->decidedIn($viewer, $year, $projectId, $status);

        // Một truy vấn gom theo (dự án, tháng); tháng đổi sang giờ Việt Nam ngay trong SQL
        $cells = $decidedInYear(ProposalStatus::Approved)
            ->toBase()
            ->selectRaw("project_id, extract(month from (decided_at at time zone 'UTC') at time zone '".self::TIMEZONE."')::int as month, sum(amount) as amount, count(*) as count")
            ->groupBy('project_id', 'month')
            ->get();

        $projects = Project::query()->whereIn('id', $cells->pluck('project_id')->unique())->orderBy('code')->get();
        $emptyMonths = array_fill(1, 12, 0);
        $monthTotals = $emptyMonths;
        $rows = [];

        foreach ($projects as $project) {
            $months = $emptyMonths;
            $count = 0;

            foreach ($cells->where('project_id', $project->id) as $cell) {
                $months[(int) $cell->month] = (int) $cell->amount;
                $monthTotals[(int) $cell->month] += (int) $cell->amount;
                $count += (int) $cell->count;
            }

            $rows[] = ['project' => "{$project->code} – {$project->name}", 'months' => $months, 'total' => array_sum($months), 'count' => $count];
        }

        $categories = $decidedInYear(ProposalStatus::Approved)
            ->toBase()
            ->selectRaw('category, sum(amount) as amount, count(*) as count')
            ->groupBy('category')
            ->orderByDesc('amount')
            ->get()
            ->map(fn ($row) => [
                'label' => ProposalCategory::tryFrom($row->category)?->getLabel() ?? $row->category,
                'amount' => (int) $row->amount,
                'count' => (int) $row->count,
            ])
            ->all();

        $pending = $this->base($viewer, $projectId)->where('status', ProposalStatus::Pending->value)
            ->toBase()->selectRaw('coalesce(sum(amount), 0) as amount, count(*) as count')->first();

        return [
            'year' => $year,
            'project_id' => $projectId,
            'approved' => ['amount' => array_sum($monthTotals), 'count' => (int) $cells->sum('count')],
            'pending' => ['amount' => (int) $pending->amount, 'count' => (int) $pending->count],
            'rejected' => ['count' => $decidedInYear(ProposalStatus::Rejected)->count()],
            'rows' => $rows,
            'month_totals' => $monthTotals,
            'categories' => $categories,
        ];
    }

    /**
     * Tổng tiền và số phiếu duyệt xong trong tháng hiện tại (giờ Việt Nam), cho thẻ trên bảng điều khiển.
     *
     * @return array{amount: int, count: int}
     */
    public function approvedThisMonth(User $viewer): array
    {
        $start = now(self::TIMEZONE)->startOfMonth();

        $row = $this->base($viewer)
            ->where('status', ProposalStatus::Approved->value)
            ->where('decided_at', '>=', $start->clone()->utc()->format('Y-m-d H:i:s'))
            ->where('decided_at', '<', $start->clone()->addMonth()->utc()->format('Y-m-d H:i:s'))
            ->toBase()
            ->selectRaw('coalesce(sum(amount), 0) as amount, count(*) as count')
            ->first();

        return ['amount' => (int) $row->amount, 'count' => (int) $row->count];
    }

    /**
     * Danh sách phiếu đã duyệt xong trong năm, theo thứ tự ngày duyệt (cho kế toán đối chiếu).
     *
     * @return EloquentCollection<int, Proposal>
     */
    public function approvedProposals(User $viewer, int $year, ?int $projectId = null): EloquentCollection
    {
        return $this->decidedIn($viewer, $year, $projectId, ProposalStatus::Approved)
            ->with(['project', 'requester'])
            ->orderBy('decided_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Các năm có phiếu đã kết thúc mà người xem thấy được, mới nhất trước (luôn có năm hiện tại).
     *
     * @return list<int>
     */
    public function years(User $viewer): array
    {
        return $this->base($viewer)
            ->whereNotNull('decided_at')
            ->toBase()
            ->selectRaw("distinct extract(year from (decided_at at time zone 'UTC') at time zone '".self::TIMEZONE."')::int as year")
            ->pluck('year')
            ->map(fn ($year) => (int) $year)
            ->push((int) now(self::TIMEZONE)->year)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * Dự án có phiếu mà người xem thấy được, để chọn lọc.
     *
     * @return array<int, string>
     */
    public function projects(User $viewer): array
    {
        return Project::query()
            ->whereIn('id', $this->base($viewer)->select('project_id'))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Project $p) => [$p->id => "{$p->code} – {$p->name}"])
            ->all();
    }

    private function decidedIn(User $viewer, int $year, ?int $projectId, ProposalStatus $status): Builder
    {
        [$from, $to] = $this->yearInUtc($year);

        return $this->base($viewer, $projectId)
            ->where('status', $status->value)
            ->where('decided_at', '>=', $from)
            ->where('decided_at', '<', $to);
    }

    private function base(User $viewer, ?int $projectId = null): Builder
    {
        return Proposal::query()
            ->visibleTo($viewer)
            ->when($projectId, fn (Builder $q) => $q->where('project_id', $projectId));
    }

    /**
     * Năm theo lịch Việt Nam, đổi ra mốc UTC (cột decided_at lưu giờ UTC) để lọc bằng chỉ mục.
     *
     * @return array{string, string}
     */
    private function yearInUtc(int $year): array
    {
        $start = Carbon::create($year, 1, 1, 0, 0, 0, self::TIMEZONE);

        return [
            $start->clone()->utc()->format('Y-m-d H:i:s'),
            $start->clone()->addYear()->utc()->format('Y-m-d H:i:s'),
        ];
    }
}
