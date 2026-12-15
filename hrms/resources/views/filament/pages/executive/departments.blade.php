<x-filament-panels::page>
    @php
        $rows = $this->rows();
        $total = $rows->last();
        $depts = $rows->slice(0, -1);
        $approvals = $this->approvals();
        $pct = fn (?float $v) => $v === null ? '–' : number_format($v, 1).'%';
        $lateGrade = fn (?float $v) => $v === null || $total['late_rate'] === null ? 'none' : ($v > $total['late_rate'] * 1.5 ? 'bad' : ($v > $total['late_rate'] ? 'warn' : 'ok'));
        $maxLate = max(1, $depts->max('late_rate'));
        $maxOt = max(1, $depts->max('ot_per_person'));
    @endphp
    <div class="pb-team pb-exec">
        <div class="pb-day-top">
            <h2>เทียบหน่วยงาน · {{ static::MONTHS[now()->month] }} {{ now()->year + 543 }} (ถึงวันนี้)</h2>
            <span class="pb-day-asof"><em class="pb-tag is-ok">ตามเกณฑ์</em> <em class="pb-tag is-warn">เฝ้าระวัง</em> <em class="pb-tag is-bad">เกินเกณฑ์</em></span>
        </div>

        <section class="pb-panel pb-scroll">
            <table class="pb-xtable">
                <thead><tr><th>หน่วยงาน</th><th>คน</th><th>มาทำงาน</th><th>มาสายตามจริง</th><th>ขาดไม่วางแผน</th><th>สัดส่วน OT</th><th>OT เกิน 36 ชม.</th><th>ลาออก 12 เดือน</th><th>กำลังคนเทียบแผน</th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr @class(['is-total' => $r['total'] ?? false])>
                            <th>{{ $r['name'] }}</th>
                            <td>{{ $r['people'] }}</td>
                            <td class="is-{{ $r['grades']['attendance'] }}">{{ $pct($r['attendance']) }}</td>
                            <td class="is-{{ $lateGrade($r['late_rate']) }}">{{ $pct($r['late_rate']) }}</td>
                            <td class="is-{{ $r['grades']['unplanned'] }}">{{ $pct($r['unplanned_rate']) }}</td>
                            <td>{{ $pct($r['ot_share']) }}</td>
                            <td class="is-{{ $r['over'] ? 'bad' : 'ok' }}">{{ $r['over'] }} คน</td>
                            <td class="is-{{ $r['grades']['turnover'] }}">{{ $pct($r['turnover']) }}</td>
                            <td class="is-off">ยังไม่เปิดใช้</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="pb-day-notes">มาสายตามจริง: เหลือง = สูงกว่าค่าเฉลี่ยบริษัท, แดง = สูงกว่า 1.5 เท่า · OT เกิน 36 ชม. นับจาก 7 วันล่าสุดที่มีข้อมูล · ฝ่ายที่ไม่ต้องสแกนนิ้วไม่แสดง</p>
        </section>

        <div class="pb-hr-cols">
            <section class="pb-panel">
                <h3 class="pb-hr-sub">อัตรามาสายตามจริงเทียบค่าเฉลี่ยบริษัท (%) <small>เส้นตั้ง = ค่าเฉลี่ย {{ $pct($total['late_rate']) }}</small></h3>
                @foreach ($depts->sortByDesc('late_rate') as $r)
                    <div class="pb-hbar is-{{ $lateGrade($r['late_rate']) }}">
                        <span>{{ $r['name'] }}</span>
                        <div><i style="width:{{ ($r['late_rate'] ?? 0) / $maxLate * 100 }}%"></i>@if ($total['late_rate'])<u style="left:{{ min(100, $total['late_rate'] / $maxLate * 100) }}%"></u>@endif</div>
                        <b>{{ $r['late_rate'] === null ? '–' : number_format($r['late_rate'], 1) }}</b>
                    </div>
                @endforeach
            </section>
            <section class="pb-panel">
                <h3 class="pb-hr-sub">ชั่วโมง OT ต่อคน เดือน{{ static::MONTHS[now()->subMonthNoOverflow()->month] }} <small>ชั่วโมง OT รวม ÷ จำนวนพนักงานของหน่วยงาน</small></h3>
                @foreach ($depts->sortByDesc('ot_per_person') as $r)
                    <div class="pb-hbar"><span>{{ $r['name'] }}</span><div><i style="width:{{ $r['ot_per_person'] / $maxOt * 100 }}%"></i></div><b>{{ number_format($r['ot_per_person'], 1) }}</b></div>
                @endforeach
            </section>
        </div>

        <section class="pb-panel pb-scroll">
            <h3 class="pb-hr-sub">ความเร็วการอนุมัติรายผู้อนุมัติ · 30 วันล่าสุด <small>ใบลา ใบบันทึกเวลา คำขอ OT · กำหนด {{ \App\Filament\Widgets\HrWorkToday::SLA_HOURS }} ชม. ต่อลำดับ</small></h3>
            <table class="pb-xtable">
                <thead><tr><th>ผู้อนุมัติ</th><th>รายการ</th><th>เวลามัธยฐาน</th><th>อนุมัติภายใน 24 ชม.</th><th>ค้างตอนนี้</th></tr></thead>
                <tbody>
                    @forelse ($approvals as $a)
                        <tr>
                            <th>{{ $a['name'] }}</th>
                            <td>{{ $a['items'] }}</td>
                            <td class="is-{{ $a['median'] > 48 ? 'bad' : ($a['median'] > 24 ? 'warn' : 'ok') }}">{{ $a['median'] }} ชม.</td>
                            <td>{{ number_format($a['within24']) }}%</td>
                            <td>{{ $a['waiting'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="is-none">ยังไม่มีรายการที่อนุมัติใน 30 วันล่าสุด</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
</x-filament-panels::page>
