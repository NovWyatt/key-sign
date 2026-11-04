@php
    use App\Support\ProposalDocument;

    $stateLabel = [
        'approved' => 'Đã duyệt',
        'rejected' => 'Từ chối',
        'returned' => 'Trả về sửa',
        'current' => 'Đang chờ duyệt',
        'waiting' => 'Chưa tới lượt',
        'void' => 'Không cần',
    ];
    $signLabel = [
        'approved' => 'Đã ký điện tử',
        'rejected' => 'Từ chối',
        'returned' => 'Trả về sửa',
        'current' => 'Chờ ký',
        'waiting' => 'Chưa tới lượt',
        'void' => '—',
    ];
    $signWidth = round(100 / (count($doc['steps']) + 1), 2);
@endphp
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Phiếu {{ $doc['code'] }}</title>
<style>
    @page { margin: 12mm 14mm 16mm 14mm; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { font-size: 9pt; color: #1f2937; line-height: 1.35; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .mono { font-family: "DejaVu Sans Mono", monospace; font-size: 7pt; }
    .muted { color: #6b7280; }
    .small { font-size: 7.5pt; }
    .org { font-weight: bold; font-size: 9pt; text-transform: uppercase; }
    h1 { text-align: center; font-size: 15pt; margin: 10pt 0 4pt; text-transform: uppercase; }
    .status { text-align: center; margin-bottom: 8pt; }
    .badge { padding: 3pt 10pt; border: 1.2pt solid; font-weight: bold; font-size: 9.5pt; text-transform: uppercase; }
    .tone-approved { color: #15803d; border-color: #15803d; }
    .tone-pending, .tone-returned, .tone-current { color: #b45309; border-color: #b45309; }
    .tone-rejected { color: #b91c1c; border-color: #b91c1c; }
    .tone-cancelled, .tone-waiting, .tone-void { color: #6b7280; border-color: #6b7280; }
    .fields td { padding: 2pt 0; }
    .fields td.label { width: 27mm; color: #4b5563; }
    .amount { font-size: 11pt; font-weight: bold; }
    .desc-label { float: left; width: 27mm; color: #4b5563; padding-top: 2pt; }
    .desc { margin-left: 27mm; padding-top: 2pt; }
    h2 { font-size: 10pt; margin: 10pt 0 4pt; padding-bottom: 2pt; border-bottom: 0.8pt solid #d1d5db; }
    .grid th, .grid td { border: 0.6pt solid #d1d5db; padding: 3pt 4pt; text-align: left; }
    .grid th { background: #f3f4f6; font-size: 8pt; }
    .signs { margin-top: 10pt; }
    .signs td { border: 0.6pt solid #9ca3af; text-align: center; padding: 5pt 3pt 6pt; height: 23mm; }
    .sign-title { font-weight: bold; font-size: 8pt; }
    .sign-state { font-weight: bold; margin: 5pt 0 4pt; text-transform: uppercase; font-size: 8.5pt; }
    .verify { margin-top: 10pt; border-top: 0.8pt solid #d1d5db; }
    .verify td { padding-top: 6pt; }
</style>
</head>
<body>

<table>
    <tr>
        <td>
            @if (filled($organization))
                <div class="org">{{ $organization }}</div>
            @endif
            <div class="muted">{{ $appName }}</div>
        </td>
        <td style="text-align: right">
            <div><strong>Số phiếu: {{ $doc['code'] }}</strong></div>
            <div class="muted small">Nộp lúc {{ $doc['submitted_at'] ?? '—' }} · lần nộp thứ {{ $doc['round'] }}</div>
        </td>
    </tr>
</table>

<h1>{{ $doc['heading'] }}</h1>
<div class="status"><span class="badge tone-{{ $doc['status']['tone'] }}">{{ $doc['status']['label'] }}</span></div>

<table class="fields">
    <tr><td class="label">Dự án</td><td>{{ $doc['project'] }}</td></tr>
    <tr><td class="label">Người lập</td><td>{{ $doc['requester'] }}</td></tr>
    <tr><td class="label">Loại đề xuất</td><td>{{ $doc['category'] }}</td></tr>
    <tr><td class="label">Đề xuất</td><td><strong>{{ $doc['title'] }}</strong></td></tr>
    <tr><td class="label">Số tiền</td><td class="amount">{{ $doc['amount'] }}</td></tr>
    <tr><td class="label">Bằng chữ</td><td><em>{{ $doc['amount_words'] }}</em></td></tr>
</table>
{{-- Mô tả dài tới 5000 ký tự: để ngoài bảng vì dompdf không ngắt trang giữa một ô bảng (chữ bị cắt mất) --}}
<div class="desc-label">Mô tả, lý do</div>
<div class="desc">{!! nl2br(e($doc['description'])) !!}</div>

<h2>File báo giá đính kèm</h2>
<table class="grid">
    <tr><th style="width: 5mm">#</th><th>Tên file</th><th style="width: 22mm">Dung lượng</th><th style="width: 58mm">SHA-256 (dấu vân tay của file)</th></tr>
    @foreach ($doc['attachments'] as $i => $file)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $file['name'] }}</td>
            <td>{{ $file['size'] }}</td>
            <td class="mono">{{ ProposalDocument::groupHash($file['sha256']) }}</td>
        </tr>
    @endforeach
</table>

<h2>Quá trình duyệt (lần nộp thứ {{ $doc['round'] }}, cần {{ $doc['required_levels'] }} cấp)</h2>
<table class="grid">
    <tr><th style="width: 9mm">Cấp</th><th style="width: 44mm">Người duyệt</th><th style="width: 30mm">Kết quả</th><th style="width: 30mm">Thời điểm</th><th>Ý kiến</th></tr>
    @foreach ($doc['steps'] as $step)
        <tr>
            <td>{{ $step['level'] }}</td>
            <td>
                {{ $step['name'] ?? '—' }}
                @if (filled($step['on_behalf_of']))<br><span class="small">thay mặt {{ $step['on_behalf_of'] }}</span>@endif
                @if (filled($step['position']))<br><span class="muted small">{{ $step['position'] }}</span>@endif
            </td>
            <td class="tone-{{ $step['state'] }}">
                {{ $stateLabel[$step['state']] ?? $step['state'] }}
                @if ($step['signed_with'] === 'totp')<br><span class="muted small">ký bằng mã xác thực</span>@endif
            </td>
            <td>{{ $step['at'] ?? '' }}</td>
            <td>{!! filled($step['comment']) ? nl2br(e($step['comment'])) : '' !!}</td>
        </tr>
    @endforeach
</table>

<table class="signs">
    <tr>
        <td style="width: {{ $signWidth }}%">
            <div class="sign-title">NGƯỜI LẬP</div>
            <div class="sign-state tone-approved">Đã nộp</div>
            <div>{{ $doc['submitted_by'] ?? $doc['requester'] }}</div>
            <div class="muted small">{{ $doc['submitted_at'] }}</div>
        </td>
        @foreach ($doc['steps'] as $step)
            <td style="width: {{ $signWidth }}%">
                <div class="sign-title">DUYỆT CẤP {{ $step['level'] }}</div>
                <div class="sign-state tone-{{ $step['state'] }}">{{ $signLabel[$step['state']] ?? $step['state'] }}</div>
                @if (filled($step['name']))
                    <div>{{ $step['name'] }}</div>
                    @if (filled($step['on_behalf_of']))<div class="small">thay mặt {{ $step['on_behalf_of'] }}</div>@endif
                    @if (filled($step['position']))<div class="muted small">{{ $step['position'] }}</div>@endif
                    <div class="muted small">{{ $step['at'] }}</div>
                @endif
            </td>
        @endforeach
    </tr>
</table>

<table class="verify">
    <tr>
        <td style="width: 27mm"><img src="{{ $qr }}" alt="QR" style="width: 24mm; height: 24mm"></td>
        <td>
            <strong>Kiểm tra bản in:</strong> quét mã QR để đối chiếu với hệ thống; nội dung, người ký và file báo giá phải trùng khớp.
            Người duyệt ký điện tử bằng mật khẩu và mã một lần trên điện thoại, không cần chữ ký tay.<br>
            <span class="muted small">Mã kiểm tra:</span> <span class="mono">{{ ProposalDocument::groupHash($doc['hash']) }}</span><br>
            <span class="muted small">{{ $verifyUrl }}</span><br>
            <span class="muted small">Bản in phản ánh nhật ký duyệt đến {{ $doc['as_of'] }}. In lúc {{ $printedAt }} bởi {{ $printedBy }}.</span>
        </td>
    </tr>
</table>

</body>
</html>
