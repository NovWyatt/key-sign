@php
    $money = fn (int $amount) => number_format($amount, 0, ',', '.');
    $cell = fn (int $amount) => $amount === 0 ? '–' : $money($amount);
@endphp

<x-filament-panels::page>
    <style>
        .ks-filters { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: end; }
        .ks-filters label { display: grid; gap: 0.25rem; font-size: 0.875rem; font-weight: 500; }
        .ks-stats { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); }
        .ks-stat-label { font-size: 0.875rem; opacity: 0.7; }
        .ks-stat-value { font-size: 1.5rem; font-weight: 600; font-variant-numeric: tabular-nums; }
        .ks-stat-note { font-size: 0.8125rem; opacity: 0.7; }
        .ks-scroll { overflow-x: auto; }
        .ks-report { width: 100%; border-collapse: collapse; font-size: 0.8125rem; font-variant-numeric: tabular-nums; }
        .ks-report th, .ks-report td { padding: 0.5rem 0.625rem; white-space: nowrap; }
        .ks-report th { font-weight: 600; text-align: right; opacity: 0.75; }
        .ks-report td { text-align: right; }
        .ks-report th:first-child, .ks-report td:first-child { text-align: left; }
        .ks-report tbody tr { border-top: 1px solid rgba(127, 127, 127, 0.2); }
        .ks-report tfoot tr { border-top: 2px solid rgba(127, 127, 127, 0.4); font-weight: 600; }
        .ks-report .ks-total { font-weight: 600; }
        .ks-report .ks-muted { opacity: 0.45; }
    </style>

    <div class="ks-filters">
        <label>
            Năm
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="year">
                    @foreach ($years as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </label>
        <label>
            Dự án
            <x-filament::input.wrapper>
                <x-filament::input.select wire:model.live="project">
                    <option value="">Tất cả dự án</option>
                    @foreach ($projects as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </label>
    </div>

    <div class="ks-stats">
        <x-filament::section>
            <div class="ks-stat-label">Đã duyệt năm {{ $report['year'] }}</div>
            <div class="ks-stat-value">{{ $money($report['approved']['amount']) }} ₫</div>
            <div class="ks-stat-note">{{ $report['approved']['count'] }} phiếu</div>
        </x-filament::section>
        <x-filament::section>
            <div class="ks-stat-label">Đang chờ duyệt (hiện tại)</div>
            <div class="ks-stat-value">{{ $money($report['pending']['amount']) }} ₫</div>
            <div class="ks-stat-note">{{ $report['pending']['count'] }} phiếu</div>
        </x-filament::section>
        <x-filament::section>
            <div class="ks-stat-label">Bị từ chối năm {{ $report['year'] }}</div>
            <div class="ks-stat-value">{{ $report['rejected']['count'] }}</div>
            <div class="ks-stat-note">phiếu</div>
        </x-filament::section>
    </div>

    <x-filament::section heading="Theo dự án và tháng" description="Đơn vị: đồng.">
        @if ($report['rows'] === [])
            <p style="margin: 0; opacity: 0.7;">Chưa có phiếu nào được duyệt xong trong năm {{ $report['year'] }}.</p>
        @else
            <div class="ks-scroll">
                <table class="ks-report">
                    <thead>
                        <tr>
                            <th>Dự án</th>
                            @foreach (range(1, 12) as $month)
                                <th>T{{ $month }}</th>
                            @endforeach
                            <th>Cả năm</th>
                            <th>Số phiếu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($report['rows'] as $row)
                            <tr>
                                <td>{{ $row['project'] }}</td>
                                @foreach ($row['months'] as $amount)
                                    <td @class(['ks-muted' => $amount === 0])>{{ $cell($amount) }}</td>
                                @endforeach
                                <td class="ks-total">{{ $money($row['total']) }}</td>
                                <td>{{ $row['count'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    @if (count($report['rows']) > 1)
                        <tfoot>
                            <tr>
                                <td>Tổng cộng</td>
                                @foreach ($report['month_totals'] as $amount)
                                    <td @class(['ks-muted' => $amount === 0])>{{ $cell($amount) }}</td>
                                @endforeach
                                <td>{{ $money($report['approved']['amount']) }}</td>
                                <td>{{ $report['approved']['count'] }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        @endif
    </x-filament::section>

    @if ($report['categories'] !== [])
        <x-filament::section heading="Theo loại đề xuất">
            <table class="ks-report" style="width: auto;">
                <thead>
                    <tr>
                        <th>Loại</th>
                        <th>Số tiền (đồng)</th>
                        <th>Số phiếu</th>
                        <th>Tỷ lệ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($report['categories'] as $category)
                        <tr>
                            <td>{{ $category['label'] }}</td>
                            <td>{{ $money($category['amount']) }}</td>
                            <td>{{ $category['count'] }}</td>
                            <td>{{ number_format(100 * $category['amount'] / max(1, $report['approved']['amount']), 1, ',', '.') }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>
