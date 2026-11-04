<?php

namespace App\Services;

use App\Models\Proposal;
use App\Models\User;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Xuất báo cáo chi tiêu ra Excel (XLSX). Số tiền ghi dạng số nguyên (đồng) kèm định dạng
 * nhóm nghìn, nên mở ra là cộng, lọc, vẽ biểu đồ được ngay; không dùng CSV vì Excel tiếng Việt
 * hiểu dấu phẩy/chấm khác nhau tùy máy và dễ vỡ cột.
 */
final class SpendingReportXlsx
{
    public function __construct(private readonly SpendingReport $report) {}

    public function write(User $viewer, int $year, ?int $projectId, string $path): void
    {
        $data = $this->report->build($viewer, $year, $projectId);
        $money = (new Style)->setFormat('#,##0');
        $bold = (new Style)->setFontBold();
        $boldMoney = (new Style)->setFontBold()->setFormat('#,##0');

        $writer = new Writer;
        $writer->openToFile($path);

        // Trang 1: dự án × tháng
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Theo dự án');
        $sheet->setColumnWidth(36, 1);
        $sheet->setColumnWidthForRange(14, 2, 15);
        $writer->addRow(Row::fromValues(["Chi tiêu đã duyệt năm {$year} (đồng), tính theo ngày duyệt xong"], $bold));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Dự án', ...array_map(fn (int $m) => "T{$m}", range(1, 12)), 'Cả năm', 'Số phiếu'], $bold));
        foreach ($data['rows'] as $row) {
            $writer->addRow(Row::fromValuesWithStyles(
                [$row['project'], ...array_values($row['months']), $row['total'], $row['count']],
                columnStyles: array_fill(1, 13, $money),
            ));
        }
        $writer->addRow(Row::fromValuesWithStyles(
            ['Tổng cộng', ...array_values($data['month_totals']), $data['approved']['amount'], $data['approved']['count']],
            $bold,
            array_fill(1, 13, $boldMoney),
        ));

        // Trang 2: theo loại đề xuất
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Theo loại');
        $sheet->setColumnWidth(24, 1);
        $sheet->setColumnWidth(16, 2, 3);
        $writer->addRow(Row::fromValues(['Loại', 'Số tiền (đồng)', 'Số phiếu'], $bold));
        foreach ($data['categories'] as $category) {
            $writer->addRow(Row::fromValuesWithStyles([$category['label'], $category['amount'], $category['count']], columnStyles: [1 => $money]));
        }

        // Trang 3: từng phiếu, để đối chiếu với chứng từ
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Danh sách phiếu');
        $sheet->setColumnWidth(14, 1, 2);
        $sheet->setColumnWidth(30, 3);
        $sheet->setColumnWidth(50, 4);
        $sheet->setColumnWidth(12, 5);
        $sheet->setColumnWidth(16, 6);
        $sheet->setColumnWidth(24, 7);
        $date = (new Style)->setFormat('dd/mm/yyyy');
        $writer->addRow(Row::fromValues(['Mã phiếu', 'Ngày duyệt', 'Dự án', 'Đề xuất', 'Loại', 'Số tiền (đồng)', 'Người lập', 'Số cấp duyệt'], $bold));
        foreach ($this->report->approvedProposals($viewer, $year, $projectId) as $proposal) {
            /** @var Proposal $proposal */
            $writer->addRow(Row::fromValuesWithStyles([
                $proposal->code,
                // Ô ngày thật (không phải chữ) để Excel sắp xếp, lọc theo ngày được; lấy ngày theo giờ Việt Nam
                new DateTimeImmutable($proposal->decided_at->clone()->timezone('Asia/Ho_Chi_Minh')->toDateString()),
                "{$proposal->project->code} – {$proposal->project->name}",
                $proposal->title,
                $proposal->category->getLabel(),
                $proposal->amount,
                $proposal->requester->name,
                $proposal->required_levels,
            ], columnStyles: [1 => $date, 5 => $money]));
        }

        $writer->close();
    }
}
