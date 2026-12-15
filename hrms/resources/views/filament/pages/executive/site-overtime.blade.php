<x-filament-panels::page>
    @php
        $months = $this->months();
        $pulledAt = $this->pulledAt();
        $label = fn (string $ym) => static::MONTHS[(int) substr($ym, 5)].' '.((int) substr($ym, 0, 4) + 543);
        $h = fn (?float $v) => $v === null ? '–' : number_format($v, 1);
        $x = fn (?float $v) => $v === null ? '–' : number_format($v, 1).' เท่า';
    @endphp
    {{-- สลับเดือนฝั่งเบราว์เซอร์ (คำนวณ 12 เดือนครั้งเดียวตอนเปิดหน้า); เริ่มที่เดือนล่าสุดที่ครบเดือน --}}
    <div class="pb-team pb-exec" x-data="{ month: @js(today()->subMonthNoOverflow()->format('Y-m')) }">
        <div class="pb-day-top">
            <h2>OT โฟร์แมนเทียบคนงาน · รายเดือนต่อไซต์</h2>
            <select x-model="month" class="pb-select" aria-label="เลือกเดือน">
                @foreach (array_reverse(array_keys($months)) as $ym)
                    <option value="{{ $ym }}">{{ $label($ym) }}</option>
                @endforeach
            </select>
        </div>

        <section class="pb-panel pb-scroll">
            @foreach ($months as $ym => $rows)
                <table class="pb-xtable" x-show="month === @js($ym)" x-cloak>
                    <thead><tr>
                        <th>ไซต์ · {{ $label($ym) }}</th><th>โฟร์แมน</th><th>OT โฟร์แมน (ชม.)<small>ตามสแกน</small></th><th>OT ที่อนุมัติ (ชม.)<small>ใบขอ OT</small></th><th>เฉลี่ยต่อโฟร์แมน</th>
                        <th>คนงาน<small>(ที่มี OT)</small></th><th>OT คนงาน (ชม.)</th><th>เฉลี่ยต่อคนงาน</th><th>โฟร์แมน : คนงาน<small>เทียบค่าเฉลี่ยต่อคน</small></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($rows as $r)
                            <tr @class(['is-total' => $r['total'] ?? false])>
                                <th>{{ $r['site'] }}@if ($r['unmapped'])<small>ยังไม่จับคู่กับไซต์ในระบบนี้</small>@endif</th>
                                <td>{{ $r['foremen'] ?: '–' }}</td>
                                <td>{{ $r['foremen'] ? $h($r['foreman_ot']) : '–' }}</td>
                                <td>{{ $r['foreman_ot_approved'] ? $h($r['foreman_ot_approved']) : '–' }}</td>
                                <td>{{ $h($r['foreman_avg']) }}</td>
                                <td>{{ $r['workers'] ? number_format($r['workers']).' ('.number_format($r['ot_workers']).')' : '–' }}</td>
                                <td>{{ $r['workers'] ? $h($r['worker_ot']) : '–' }}</td>
                                <td>{{ $h($r['worker_avg']) }}</td>
                                <td>{{ $x($r['ratio']) }}</td>
                            </tr>
                        @endforeach
                        @if ($rows->count() <= 1)
                            <tr><td colspan="9" class="is-none">ยังไม่มีข้อมูล OT ของเดือนนี้</td></tr>
                        @endif
                    </tbody>
                </table>
            @endforeach
            <p class="pb-day-notes">
                OT โฟร์แมน = เวลาที่อยู่เกินเวลาเลิกกะตามสแกน ตั้งแต่ {{ (int) \App\Support\HrRules::value('ot_scan_min_minutes') }} นาที ไม่ปัดเศษ ไม่รวมมาวันหยุด — ยังไม่ใช่ OT ที่อนุมัติหรือจ่ายเงิน ·
                OT คนงาน = ยอดจากระบบค่าแรงคนงาน (ADMS): ส่วนเกินหลัง 17:00 ปัดเศษครึ่งชั่วโมง รวมที่แอดมินค่าแรงแก้ ·
                โฟร์แมนนับเข้าไซต์ของหน่วยงานที่สังกัดในวันนั้น (ย้ายไซต์กลางเดือนนับทั้งสองไซต์) ·
                {{ $pulledAt ? 'ดึงยอดคนงานล่าสุด '.\Carbon\Carbon::parse($pulledAt)->format('d/m H:i') : 'ยังไม่ได้ดึงยอดคนงานจาก ADMS' }}
            </p>
        </section>

        <section class="pb-panel pb-scroll">
            <h3 class="pb-hr-sub">ทุกไซต์ · 12 เดือนล่าสุด <small>ชั่วโมง OT รวม และค่าเฉลี่ยต่อคน</small></h3>
            <table class="pb-xtable">
                <thead><tr><th>เดือน</th><th>โฟร์แมน</th><th>OT โฟร์แมน (ชม.)</th><th>เฉลี่ยต่อโฟร์แมน</th><th>คนงาน</th><th>OT คนงาน (ชม.)</th><th>เฉลี่ยต่อคนงาน</th><th>โฟร์แมน : คนงาน</th></tr></thead>
                <tbody>
                    @foreach (array_reverse($months, true) as $ym => $monthRows)
                        @php $t = $monthRows->last(); @endphp
                        <tr>
                            <th>{{ $label($ym) }}</th>
                            <td>{{ $t['foremen'] ?: '–' }}</td>
                            <td>{{ $t['foremen'] ? $h($t['foreman_ot']) : '–' }}</td>
                            <td>{{ $h($t['foreman_avg']) }}</td>
                            <td>{{ $t['workers'] ? number_format($t['workers']) : '–' }}</td>
                            <td>{{ $t['workers'] ? $h($t['worker_ot']) : '–' }}</td>
                            <td>{{ $h($t['worker_avg']) }}</td>
                            <td>{{ $x($t['ratio']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    </div>
</x-filament-panels::page>
