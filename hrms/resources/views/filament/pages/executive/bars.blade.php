{{-- กราฟแท่งรายเดือน: $values = [ป้าย => ค่า|null], $lines = [ค่า => 'warn'|'bad'] เส้นเกณฑ์, $unit ต่อท้ายตัวเลข --}}
@php
    $lines ??= [];
    $top = max(1, max([...array_map('floatval', $values), ...array_keys($lines)])) * 1.2;
@endphp
<div class="pb-chart" role="img" aria-label="{{ $label }}: {{ collect($values)->map(fn ($v, $k) => $k.' '.($v ?? 'ไม่มีข้อมูล').($unit ?? ''))->join(', ') }}">
    @foreach ($values as $key => $value)
        <div class="pb-chart-col">
            <div class="pb-chart-plot">
                @foreach ($lines as $at => $tone)<u class="is-{{ $tone }}" style="bottom:{{ $at / $top * 100 }}%"></u>@endforeach
                <b>{{ $value === null ? '–' : rtrim(rtrim(number_format($value, 1), '0'), '.') }}</b>
                <i class="{{ $loop->last ? 'is-now' : '' }}" style="height:{{ ($value ?? 0) / $top * 100 }}%"></i>
            </div>
            <span>{{ $key }}</span>
        </div>
    @endforeach
</div>
