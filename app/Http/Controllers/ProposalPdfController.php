<?php

namespace App\Http\Controllers;

use App\Models\Proposal;
use App\Services\ProposalPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Bản in PDF của phiếu: ai xem được phiếu thì in được; phiếu chưa nộp lần nào thì chưa có gì để in. */
class ProposalPdfController extends Controller
{
    public function __invoke(Request $request, Proposal $proposal, ProposalPdf $pdf): Response
    {
        Gate::authorize('view', $proposal);
        abort_if($proposal->round === 0, 404);

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf->render($proposal, $request->user()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, "{$proposal->code}.pdf"),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
