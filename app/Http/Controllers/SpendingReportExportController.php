<?php

namespace App\Http\Controllers;

use App\Services\SpendingReport;
use App\Services\SpendingReportXlsx;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** File Excel của báo cáo chi tiêu, cùng bộ lọc với trang báo cáo; chỉ gồm phiếu người tải được xem. */
class SpendingReportExportController extends Controller
{
    public function __invoke(Request $request, SpendingReport $report, SpendingReportXlsx $xlsx): BinaryFileResponse
    {
        $user = $request->user();
        $year = $request->integer('nam') ?: (int) now('Asia/Ho_Chi_Minh')->year;
        $projectId = $request->integer('du-an') ?: null;

        abort_unless($year >= 2000 && $year <= 2100, 404);
        abort_if($projectId !== null && ! array_key_exists($projectId, $report->projects($user)), 404);

        $path = tempnam(sys_get_temp_dir(), 'key-sign-report-');
        $xlsx->write($user, $year, $projectId, $path);

        return response()
            ->download($path, "bao-cao-chi-tieu-{$year}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ])
            ->deleteFileAfterSend();
    }
}
