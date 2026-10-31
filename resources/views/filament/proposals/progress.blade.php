@php
    $progress = $getState();
    $styles = [
        'approved' => ['Đã duyệt', 'success', 'heroicon-m-check-circle'],
        'current' => ['Đang chờ duyệt', 'warning', 'heroicon-m-clock'],
        'waiting' => ['Chưa tới lượt', 'gray', 'heroicon-m-ellipsis-horizontal-circle'],
        'planned' => ['Dự kiến', 'gray', 'heroicon-m-user-circle'],
        'rejected' => ['Từ chối', 'danger', 'heroicon-m-x-circle'],
        'returned' => ['Trả về sửa', 'info', 'heroicon-m-arrow-uturn-left'],
        'void' => ['Không còn áp dụng', 'gray', 'heroicon-m-minus-circle'],
    ];
@endphp

<div style="display: grid; gap: 0.75rem;">
    <p style="margin: 0; font-weight: 600;">{{ $progress['summary'] }}</p>

    @foreach ($progress['steps'] as $step)
        @php
            [$label, $color, $icon] = $styles[$step['state']];
        @endphp
        <div style="display: flex; gap: 0.75rem; align-items: flex-start; padding: 0.75rem; border: 1px solid rgba(127, 127, 127, 0.25); border-radius: 0.5rem;">
            <div style="min-width: 4rem; font-weight: 600;">Cấp {{ $step['level'] }}</div>
            <div style="flex: 1; display: grid; gap: 0.25rem;">
                <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;">
                    <x-filament::badge :color="$color" :icon="$icon">{{ $label }}</x-filament::badge>
                    @if ($step['missing'])
                        <x-filament::badge color="danger" icon="heroicon-m-exclamation-triangle">Chưa có người duyệt, báo quản trị viên</x-filament::badge>
                    @else
                        <span>{{ $step['who'] }}</span>
                    @endif
                    @if ($step['at'])
                        <span style="opacity: 0.7;">· {{ $step['at'] }}</span>
                    @endif
                </div>
                @if ($step['comment'])
                    <div style="opacity: 0.85; white-space: pre-line;">“{{ $step['comment'] }}”</div>
                @endif
            </div>
        </div>
    @endforeach
</div>
