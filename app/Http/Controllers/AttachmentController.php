<?php

namespace App\Http\Controllers;

use App\Models\ProposalAttachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Phục vụ file báo giá từ disk private, chỉ cho người được phép xem phiếu. */
class AttachmentController extends Controller
{
    public function __invoke(Request $request, ProposalAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment);

        $disk = Storage::disk(config('key-sign.attachments.disk'));
        abort_unless($disk->exists($attachment->path), 404);

        $inline = in_array($attachment->mime, config('key-sign.attachments.inline_mimes'), true)
            && ! $request->boolean('download');

        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            // File là dữ liệu, không phải trang web: không cho chạy script hay nhúng tài nguyên
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }
}
