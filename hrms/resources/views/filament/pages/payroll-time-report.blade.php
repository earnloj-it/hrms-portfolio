<x-filament-panels::page>
    @php
        $ot = $this->otRows();
        $late = $this->lateRows();
        $rules = app(\App\Support\HrRules::class);
        $th = 'padding:.5rem .6rem;border-bottom:1px solid rgba(128,128,128,.3);text-align:';
        $td = 'padding:.4rem .6rem;border-bottom:1px solid rgba(128,128,128,.15);font-variant-numeric:tabular-nums;text-align:';
        $money = fn ($value) => $value === null ? '—' : number_format($value, 2);
        $hours = fn ($value) => $value ? rtrim(rtrim(number_format($value, 2), '0'), '.') : '';
    @endphp

    <x-date-nav mode="month" model="month" :value="$this->month" :max="now()->format('Y-m')" />

    <x-filament::section>
        <x-slot name="heading">ค่าล่วงเวลา (นับวันที่ 1 – สิ้นเดือน จ่ายวันที่ 15 เดือนถัดไป)</x-slot>
        <x-slot name="description">
            ฐานคิด = เงินเดือนจริงไม่เกิน {{ number_format($rules->get('ot_base_cap')) }} บาท ÷ {{ $rules->get('pay_days_per_month') }} วัน ÷ {{ $rules->get('pay_hours_per_day') }} ชม.
            · โอทีอั้น: เงินเดือน + OT ไม่เกิน {{ number_format($rules->get('ot_ceiling_general')) }} (ทั่วไป) / {{ number_format($rules->get('ot_ceiling_senior')) }} (Draft / วิศวกร / หัวหน้างาน)
            · "—" = ยังไม่มีเงินเดือนในระบบ
        </x-slot>
        <div style="overflow-x:auto">
            <table class="w-full text-sm" style="border-collapse:collapse;white-space:nowrap">
                <thead>
                    <tr>
                        <th style="{{ $th }}left">รหัส</th><th style="{{ $th }}left">ชื่อ-สกุล</th><th style="{{ $th }}left">หน่วยงาน</th><th style="{{ $th }}left">กลุ่มเพดาน</th>
                        @foreach (\App\Services\AttendanceSummary::OT_RATES as $rate)<th style="{{ $th }}right">x{{ $rate }} (ชม.)</th>@endforeach
                        <th style="{{ $th }}right">ค่าแรง/ชม.</th><th style="{{ $th }}right">OT คำนวณ</th><th style="{{ $th }}right">เพดาน OT</th>
                        <th style="{{ $th }}right">OT ที่จ่าย</th><th style="{{ $th }}right">ส่วนที่อั้น</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ot as $row)
                        <tr>
                            <td style="{{ $td }}left">{{ $row['employee_code'] }}</td>
                            <td style="{{ $td }}left">{{ $row['name'] }}</td>
                            <td style="{{ $td }}left">{{ $row['department'] }}</td>
                            <td style="{{ $td }}left">{{ $row['group'] }}</td>
                            @foreach (\App\Services\AttendanceSummary::OT_RATES as $rate)<td style="{{ $td }}right">{{ $hours($row['hours'][$rate] ?? 0) }}</td>@endforeach
                            <td style="{{ $td }}right">{{ $money($row['hourly']) }}</td>
                            <td style="{{ $td }}right">{{ $money($row['amount']) }}</td>
                            <td style="{{ $td }}right">{{ $money($row['cap']) }}</td>
                            <td style="{{ $td }}right;font-weight:600">{{ $money($row['payable']) }}</td>
                            <td style="{{ $td }}right">{{ $row['cut'] ? $money($row['cut']) : '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="13" style="padding:1.5rem;text-align:center;opacity:.6">เดือนนี้ยังไม่มี OT ที่อนุมัติ</td></tr>
                    @endforelse
                </tbody>
                @if ($ot->isNotEmpty())
                    <tfoot>
                        <tr style="font-weight:600">
                            <td colspan="9" style="padding:.5rem .6rem">รวม {{ $ot->count() }} คน</td>
                            <td style="{{ $td }}right">{{ $money($ot->sum('amount')) }}</td><td></td>
                            <td style="{{ $td }}right">{{ $money($ot->sum('payable')) }}</td>
                            <td style="{{ $td }}right">{{ $money($ot->sum('cut')) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">หักสายเกินอนุโลม (รอบ {{ $this->cycleLabel() }})</x-slot>
        <x-slot name="description">
            อนุโลมสายรวม {{ $rules->get('late_grace_minutes') }} นาทีต่อรอบ · ส่วนที่เกินหักตามจริง: เงินเดือน ÷ {{ $rules->get('pay_days_per_month') }} ÷ {{ $rules->get('pay_hours_per_day') }} ÷ 60 × นาที ปัดเป็นบาท
        </x-slot>
        <div style="overflow-x:auto">
            <table class="w-full text-sm" style="border-collapse:collapse;white-space:nowrap">
                <thead>
                    <tr>
                        <th style="{{ $th }}left">รหัส</th><th style="{{ $th }}left">ชื่อ-สกุล</th><th style="{{ $th }}left">หน่วยงาน</th>
                        <th style="{{ $th }}right">สายรวม (นาที)</th><th style="{{ $th }}right">หักจริง (นาที)</th><th style="{{ $th }}right">ยอดหัก (บาท)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($late as $row)
                        <tr>
                            <td style="{{ $td }}left">{{ $row['employee_code'] }}</td>
                            <td style="{{ $td }}left">{{ $row['name'] }}</td>
                            <td style="{{ $td }}left">{{ $row['department'] }}</td>
                            <td style="{{ $td }}right">{{ $row['late'] }}</td>
                            <td style="{{ $td }}right">{{ $row['minutes'] }}</td>
                            <td style="{{ $td }}right;font-weight:600">{{ $row['monthly'] ? $money($row['amount']) : 'ไม่ใช่รายเดือน' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="padding:1.5rem;text-align:center;opacity:.6">รอบนี้ไม่มีใครสายเกินอนุโลม</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
