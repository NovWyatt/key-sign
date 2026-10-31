<?php

namespace App\Services;

use App\Models\Proposal;
use App\Models\User;
use App\Support\ProposalDocument;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Bản in PDF của một phiếu đã nộp, theo dòng nhật ký mới nhất. QR trỏ tới trang kiểm tra với mã băm
 * của dòng đó, nên người cầm giấy đối chiếu được với hệ thống mà không cần tài khoản.
 */
final class ProposalPdf
{
    public function html(Proposal $proposal, User $printedBy): string
    {
        $latest = $proposal->approvals()->reorder('id', 'desc')->firstOrFail();
        $verifyUrl = route('proposals.verify', $latest->hash);

        return view('pdf.proposal', [
            'doc' => ProposalDocument::asOf($latest),
            'organization' => config('key-sign.organization'),
            'appName' => config('app.name'),
            'verifyUrl' => $verifyUrl,
            'qr' => self::qr($verifyUrl),
            'printedBy' => $printedBy->name,
            'printedAt' => now('Asia/Ho_Chi_Minh')->format('d/m/Y H:i'),
        ])->render();
    }

    public function render(Proposal $proposal, User $printedBy): string
    {
        // Không tải gì từ mạng, không chạy PHP/JS nhúng trong HTML: nội dung phiếu do người dùng nhập
        $options = (new Options)
            ->setIsRemoteEnabled(false)
            ->setIsPhpEnabled(false)
            ->setIsJavascriptEnabled(false)
            ->setIsFontSubsettingEnabled(true)
            ->setDefaultFont('DejaVu Sans')
            ->setDefaultPaperSize('a4');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($proposal, $printedBy), 'UTF-8');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $y = $canvas->get_height() - 32;
        $canvas->page_text(40, $y, "Số phiếu {$proposal->code}", $font, 7, [0.42, 0.45, 0.5]);
        $canvas->page_text($canvas->get_width() - 90, $y, 'Trang {PAGE_NUM}/{PAGE_COUNT}', $font, 7, [0.42, 0.45, 0.5]);

        return $dompdf->output();
    }

    /** PNG (base64 data URI) nét đủ để in: mỗi ô 6 px, hiển thị 28 mm. */
    private static function qr(string $url): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'eccLevel' => EccLevel::M,
            'scale' => 6,
            'quietzoneSize' => 1,
            'outputBase64' => true,
        ])))->render($url);
    }
}
