@php
    use App\Support\ProposalDocument;

    $verdicts = [
        'current' => ['good', 'Bản in khớp với hệ thống', 'Đây là bản mới nhất của phiếu. Đối chiếu từng mục dưới đây với tờ giấy bạn đang cầm: chỉ cần một chỗ khác là bản in đã bị sửa.'],
        'outdated' => ['warn', 'Bản in khớp với hệ thống nhưng đã cũ', 'Sau lúc in, phiếu đã có thêm thay đổi. Đừng dùng bản in này để thanh toán; xin bản in mới.'],
        'tampered' => ['bad', 'Nhật ký duyệt của phiếu có dấu hiệu bị sửa', 'Đừng dựa vào bản in này. Báo ngay cho quản trị viên hệ thống.'],
        'unknown' => ['bad', 'Không tìm thấy bản in nào với mã này', 'Bản in có thể là giả, hoặc đường dẫn bị chép sai.'],
    ];
    [$tone, $headline, $explain] = $verdicts[$verdict];
    $stateLabel = [
        'approved' => 'Đã duyệt', 'rejected' => 'Từ chối', 'returned' => 'Trả về sửa',
        'current' => 'Đang chờ duyệt', 'waiting' => 'Chưa tới lượt', 'void' => 'Không cần',
    ];
@endphp
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Kiểm tra bản in{{ isset($doc) ? ' '.$doc['code'] : '' }} · {{ config('app.name') }}</title>
<style>
    :root { --text: #1f2937; --muted: #6b7280; --line: #e5e7eb; --bg: #f9fafb; --card: #fff;
        --good: #15803d; --good-bg: #f0fdf4; --warn: #b45309; --warn-bg: #fffbeb; --bad: #b91c1c; --bad-bg: #fef2f2; }
    * { box-sizing: border-box; }
    body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    main { max-width: 680px; margin: 0 auto; padding: 20px 16px 40px; }
    .brand { color: var(--muted); font-size: 13px; margin-bottom: 12px; }
    .verdict { border: 2px solid; border-radius: 10px; padding: 14px 16px; margin-bottom: 18px; }
    .verdict h1 { font-size: 18px; margin: 0 0 4px; }
    .verdict p { margin: 0; }
    .good { color: var(--good); background: var(--good-bg); }
    .warn { color: var(--warn); background: var(--warn-bg); }
    .bad { color: var(--bad); background: var(--bad-bg); }
    .verdict p, .verdict .now { color: var(--text); }
    .now { margin-top: 8px; font-weight: 600; }
    section { background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: 4px 16px; margin-bottom: 14px; }
    h2 { font-size: 14px; text-transform: uppercase; letter-spacing: .03em; color: var(--muted); margin: 12px 0 4px; }
    dl { margin: 0; }
    .row { display: flex; gap: 12px; padding: 8px 0; border-top: 1px solid var(--line); }
    .row:first-of-type { border-top: 0; }
    dt { flex: 0 0 110px; color: var(--muted); }
    dd { margin: 0; flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .amount { font-size: 18px; font-weight: 700; }
    .mono { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 12.5px; }
    .muted { color: var(--muted); font-size: 13px; }
    @media (max-width: 420px) { .row { flex-direction: column; gap: 0; } dt { flex-basis: auto; } }
</style>
</head>
<body>
<main>
    <div class="brand">{{ config('app.name') }} · Kiểm tra bản in phiếu</div>

    <div class="verdict {{ $tone }}">
        <h1>{{ $headline }}</h1>
        <p>{{ $explain }}</p>
        @if (! empty($now))
            <div class="now">Hiện tại: {{ $now['status']['label'] }} (cập nhật {{ $now['as_of'] }}).</div>
        @endif
    </div>

    @isset($doc)
        <section>
            <h2>Nội dung trên bản in</h2>
            <dl>
                <div class="row"><dt>Số phiếu</dt><dd><strong>{{ $doc['code'] }}</strong> · lần nộp thứ {{ $doc['round'] }}</dd></div>
                <div class="row"><dt>Trạng thái lúc in</dt><dd>{{ $doc['status']['label'] }}</dd></div>
                <div class="row"><dt>Dự án</dt><dd>{{ $doc['project'] }}</dd></div>
                <div class="row"><dt>Người lập</dt><dd>{{ $doc['requester'] }}</dd></div>
                <div class="row"><dt>Đề xuất</dt><dd><strong>{{ $doc['title'] }}</strong><br><span class="muted">{{ $doc['category'] }}</span></dd></div>
                <div class="row"><dt>Số tiền</dt><dd><span class="amount">{{ $doc['amount'] }}</span><br><em>{{ $doc['amount_words'] }}</em></dd></div>
                <div class="row"><dt>Mô tả</dt><dd>{!! nl2br(e($doc['description'])) !!}</dd></div>
            </dl>
        </section>

        <section>
            <h2>Người duyệt</h2>
            <dl>
                @foreach ($doc['steps'] as $step)
                    <div class="row">
                        <dt>Cấp {{ $step['level'] }}</dt>
                        <dd>
                            <strong>{{ $stateLabel[$step['state']] ?? $step['state'] }}</strong>
                            @if (filled($step['name']))
                                · {{ $step['name'] }}@if (filled($step['position'])) ({{ $step['position'] }})@endif
                                @if (filled($step['on_behalf_of']))<br>thay mặt {{ $step['on_behalf_of'] }}@endif
                                <br><span class="muted">{{ $step['at'] }}@if ($step['signed_with'] === 'totp') · ký bằng mã xác thực @endif</span>
                            @endif
                            @if (filled($step['comment']))
                                <br>“{{ $step['comment'] }}”
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section>
            <h2>File báo giá</h2>
            <dl>
                @foreach ($doc['attachments'] as $file)
                    <div class="row">
                        <dt>{{ $file['size'] }}</dt>
                        <dd>{{ $file['name'] }}<br><span class="mono">{{ ProposalDocument::groupHash($file['sha256']) }}</span></dd>
                    </div>
                @endforeach
            </dl>
            <p class="muted">Dãy SHA-256 là dấu vân tay của file: file báo giá bạn nhận được phải cho ra đúng dãy này.</p>
        </section>

        <p class="muted">Mã kiểm tra: <span class="mono">{{ ProposalDocument::groupHash($doc['hash']) }}</span> · nhật ký đến {{ $doc['as_of'] }}</p>
    @endisset
</main>
</body>
</html>
