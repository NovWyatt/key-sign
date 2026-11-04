@php
    ['entries' => $entries, 'integrity' => $integrity] = $getState();
@endphp

<style>
    .ks-log { width: 100%; border-collapse: collapse; font-size: 0.875rem; }
    .ks-log th { text-align: left; font-weight: 600; opacity: 0.7; }
    .ks-log th, .ks-log td { padding: 0.5rem 0.75rem 0.5rem 0; vertical-align: top; }
    .ks-log tbody tr { border-top: 1px solid rgba(127, 127, 127, 0.2); }
</style>

<div style="display: grid; gap: 0.75rem;">
    <div>
        @if ($integrity['ok'])
            <x-filament::badge color="success" icon="heroicon-m-shield-check">
                Chuỗi băm toàn vẹn · {{ $integrity['checked'] }} bản ghi
            </x-filament::badge>
        @else
            <x-filament::badge color="danger" icon="heroicon-m-exclamation-triangle">
                Phát hiện sửa đổi ở bản ghi #{{ $integrity['broken_at'] }}: {{ $integrity['reason'] }}
            </x-filament::badge>
        @endif
    </div>

    <div style="overflow-x: auto;">
        <table class="ks-log">
            <thead>
                <tr>
                    <th>Thời gian</th>
                    <th>Thao tác</th>
                    <th>Cấp</th>
                    <th>Người thực hiện</th>
                    <th>Ghi chú</th>
                    <th>Xác nhận bằng</th>
                    <th>Mã băm</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td style="white-space: nowrap;">{{ $entry->created_at->clone()->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s') }}</td>
                        <td><x-filament::badge :color="$entry->action->getColor()">{{ $entry->action->getLabel() }}</x-filament::badge></td>
                        <td>{{ $entry->level ? 'Cấp '.$entry->level : '—' }}</td>
                        <td>{{ $entry->signerLabel() }}</td>
                        <td style="white-space: pre-line;">{{ $entry->comment }}</td>
                        <td>{{ ($entry->snapshot['signed_with'] ?? null) === 'totp' ? 'Mã xác thực' : 'Phiên đăng nhập' }}</td>
                        <td><code title="{{ $entry->hash }}">{{ substr($entry->hash, 0, 12) }}…</code></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
