@php $short = fn ($date) => $date->locale('th')->isoFormat('D MMM'); @endphp
<div class="pb-tt">
    <div class="pb-lc-bar">
        <p class="pb-tt-help" style="margin:0">@if ($row && $row['shift'])กะ {{ substr($row['shift']->start_time, 0, 5) }}–{{ substr($row['shift']->end_time, 0, 5) }} · @endif สาย/ลา/สแกน นับตามรอบ · OT นับเดือน{{ $otLabel }} (วันที่ 1 – สิ้นเดือน)</p>
        <x-date-nav mode="month" model="period" :value="$page->period" prefix="รอบ" :note="$short($cycle[0]).' – '.$short($cycle[1])" :current="$page->currentPeriod()" :max="$page->currentPeriod()" />
    </div>
    @if ($row)
        @include('filament.pages.partials.person-cycle', ['row' => $row, 'otLabel' => $otLabel, 'dayUrl' => $dayUrl ?? false])
    @else
        <div class="pb-panel pb-empty"><p><b>ไม่มีข้อมูลเวลาในรอบนี้</b><br>พนักงานยังไม่มีรหัสบนเครื่องสแกน หรือยังไม่เริ่มงานในรอบนี้</p></div>
    @endif
</div>
