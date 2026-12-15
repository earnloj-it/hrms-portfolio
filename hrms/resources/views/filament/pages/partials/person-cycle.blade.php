{{-- เวลาของ 1 คนทั้งรอบตัดยอด: สรุป + ตารางรายวัน — ใช้ในเมนูตารางเวลา (รายคน) และหน้าพนักงาน › เวลาทำงาน
     $row จาก ScanSheet::cycle(), $dayUrl: null = ปุ่ม openDay ของหน้าตารางเวลา | closure = ลิงก์ | false = ไม่ลิงก์ --}}
@php
    $s = $row['sum'];
    $hm = \App\Support\TimeBar::hhmm(...);
    $number = fn (float $v) => rtrim(rtrim(number_format($v, 2), '0'), '.');
@endphp
<dl class="pb-tt-sum">
    <div><dt>วันที่มา</dt><dd>{{ $s['came'] }}</dd></div>
    <div><dt>สายรวม {{ $s['late_source'] === 'legacyhr' ? '(ผลของ LegacyHR)' : '(คิดจากสแกน)' }}</dt><dd class="{{ $s['late'] ? 'is-late' : '' }}">{{ $s['late'] }} นาที</dd></div>
    <div><dt>สแกนไม่ครบ</dt><dd class="{{ $s['part'] ? 'is-late' : '' }}">{{ $s['part'] }} วัน</dd></div>
    <div><dt>ไม่มีสแกน</dt><dd class="{{ $s['none'] ? 'is-none' : '' }}">{{ $s['none'] }} วัน</dd></div>
    <div><dt>ลา</dt><dd class="{{ $s['leave'] ? 'is-leave' : '' }}">{{ $number($s['leave']) }} วัน</dd></div>
    <div><dt>OT ตามสแกน เดือน{{ $otLabel }}</dt><dd>{{ $hm($s['ot']) }} ชม.</dd></div>
    <div><dt>OT ตามใบที่อนุมัติ</dt><dd>{{ $hm($s['ot_approved']) }} ชม.</dd></div>
</dl>
<div class="pb-tt-panel" wire:loading.class="is-loading">
    <table class="pb-tt-table">
        <thead><tr><th>วันที่</th><th class="c">เข้า</th><th class="c">พักเที่ยง</th><th class="c">ออก</th><th class="r">สาย</th><th class="r">OT ตามสแกน</th><th>ใบขอ OT</th><th>สถานะ</th></tr></thead>
        <tbody>
            @foreach (array_reverse($row['cycle_days']) as $key => $d)
                <tr class="{{ in_array($d['status'], ['off', 'nodata', 'notyet', 'unused']) ? 'is-dim' : '' }}" wire:key="pd-{{ $key }}">
                    <th scope="row">
                    @php $dayLabel = $d['date']->locale('th')->isoFormat('dd D MMM'); @endphp
                    @if ($dayUrl === false)
                        {{ $dayLabel }}
                    @elseif ($dayUrl)
                        <a class="pb-tt-name" href="{{ $dayUrl($key) }}" title="ดูทุกคนของวันนี้">{{ $dayLabel }}</a>
                    @else
                        <button type="button" class="pb-tt-name" wire:click="openDay('{{ $key }}')" title="ดูทุกคนของวันนี้">{{ $dayLabel }}</button>
                    @endif
                </th>
                    @include('filament.pages.partials.scan-cells', ['d' => $d])
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
