<?php

namespace App\Http\Controllers;

use App\Models\ProposalApproval;
use App\Services\ApprovalLog;
use App\Support\ProposalDocument;
use Illuminate\Http\Response;

/**
 * Trang mở khi quét QR trên bản in, không cần đăng nhập (như mã tra cứu hóa đơn điện tử). Mã băm 64
 * ký tự không đoán được, và trang chỉ hiện đúng những gì đã in trên giấy cộng kết luận khớp hay không.
 */
class VerifyPrintController extends Controller
{
    public function __invoke(string $hash, ApprovalLog $log): Response
    {
        $entry = ProposalApproval::query()->with('proposal')->where('hash', $hash)->first();

        if ($entry === null) {
            return $this->page(['verdict' => 'unknown'], 404);
        }

        $proposal = $entry->proposal;
        $latest = $proposal->approvals()->reorder('id', 'desc')->first();

        return $this->page([
            'verdict' => match (true) {
                ! $log->verify($proposal)['ok'] => 'tampered',
                $latest->is($entry) => 'current',
                default => 'outdated',
            },
            'doc' => ProposalDocument::asOf($entry),
            'now' => $latest->is($entry) ? null : ProposalDocument::asOf($latest),
        ]);
    }

    private function page(array $data, int $status = 200): Response
    {
        return response()
            ->view('verify.show', $data, $status)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }
}
