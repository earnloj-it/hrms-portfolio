@php $labels = [0 => 'ยังไม่ถึงเกณฑ์ใบเตือน', 1 => 'ถึงเกณฑ์ใบเตือนครั้งที่ 1', 2 => 'ถึงเกณฑ์ใบเตือนครั้งที่ 2', 3 => 'ถึงเกณฑ์ใบเตือนครั้งที่ 3', 4 => 'ถึงเกณฑ์ผิดร้ายแรง']; @endphp
<div class="pb-tt">
    <dl class="pb-tt-sum">
        <div><dt>สายสะสมปี {{ $d['year'] + 543 }} (เกินอนุโลม)</dt><dd class="{{ $d['level'] ? 'is-late' : '' }}">{{ $d['accumulated'] }} นาที</dd></div>
        <div><dt>ระดับ</dt><dd class="{{ $d['level'] >= 3 ? 'is-none' : ($d['level'] ? 'is-late' : '') }}" style="font-size:1rem">{{ $labels[$d['level']] }}</dd></div>
        <div><dt>ใบเตือนที่ออกแล้วปีนี้</dt><dd>{{ $d['issued'] }} ใบ</dd></div>
        <div><dt>เกณฑ์ใบเตือน 1 / 2 / 3 / ร้ายแรง</dt><dd style="font-size:1rem">{{ implode(' / ', $d['thresholds']) }} นาที</dd></div>
    </dl>
</div>
