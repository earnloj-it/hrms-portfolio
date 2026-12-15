<x-filament-panels::page>
    @php
        $late = $this->lateRows();
        $bonus = $this->bonusRows();
        $thresholds = $this->thresholds();
        $months = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        $levelLabel = [0 => '—', 1 => 'ใบเตือน 1', 2 => 'ใบเตือน 2', 3 => 'ใบเตือน 3', 4 => 'ผิดร้ายแรง'];
        $levelColor = [0 => 'gray', 1 => 'warning', 2 => 'warning', 3 => 'danger', 4 => 'danger'];
        $th = 'padding:.5rem .6rem;border-bottom:1px solid rgba(128,128,128,.3);text-align:';
        $td = 'padding:.4rem .6rem;border-bottom:1px solid rgba(128,128,128,.15);font-variant-numeric:tabular-nums;text-align:';
        $num = fn ($value) => $value ? rtrim(rtrim(number_format($value, 2), '0'), '.') : '';
    @endphp

    <x-date-nav mode="year" model="year" :value="$this->year" :max="now()->format('Y')" />

    <x-filament::section>
        <x-slot name="heading">เวลาสายสะสม (เฉพาะส่วนที่เกินอนุโลมรายรอบ)</x-slot>
        <x-slot name="description">
            ใบเตือนครั้งที่ 1 / 2 / 3 เมื่อสะสมครบ {{ $thresholds[1] }} / {{ $thresholds[2] }} / {{ $thresholds[3] }} นาที · ครบ {{ $thresholds[4] }} นาที = ผิดร้ายแรง
            · ตัวเลขรายเดือน = นาทีสายที่เกินอนุโลมของรอบนั้น
        </x-slot>
        <div style="overflow-x:auto">
            <table class="w-full text-sm" style="border-collapse:collapse;white-space:nowrap">
                <thead>
                    <tr>
                        <th style="{{ $th }}left">รหัส</th><th style="{{ $th }}left">ชื่อ-สกุล</th><th style="{{ $th }}left">หน่วยงาน</th>
                        @foreach ($months as $label)<th style="{{ $th }}right">{{ $label }}</th>@endforeach
                        <th style="{{ $th }}right">สะสม (นาที)</th><th style="{{ $th }}left">ถึงเกณฑ์</th><th style="{{ $th }}left">ใบเตือนในระบบ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($late as $row)
                        <tr>
                            <td style="{{ $td }}left">{{ $row['employee_code'] }}</td>
                            <td style="{{ $td }}left">{{ $row['name'] }}</td>
                            <td style="{{ $td }}left">{{ $row['department'] }}</td>
                            @foreach (range(1, 12) as $month)
                                <td style="{{ $td }}right" title="สายรวม {{ $row['late'][$month] ?? 0 }} นาที">{{ ($row['excess'][$month] ?? 0) ?: '' }}</td>
                            @endforeach
                            <td style="{{ $td }}right;font-weight:600">{{ $row['accumulated'] ?: '' }}</td>
                            <td style="{{ $td }}left"><x-filament::badge :color="$levelColor[$row['level']]">{{ $levelLabel[$row['level']] }}</x-filament::badge></td>
                            <td style="{{ $td }}left">
                                {{ $levelLabel[$row['letters']] }}
                                @if ($row['level'] > $row['letters'])<x-filament::badge color="warning">ยังไม่ได้ออก</x-filament::badge>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="18" style="padding:1.5rem;text-align:center;opacity:.6">ปีนี้ยังไม่มีเวลาสายในระบบ</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">สรุปหักโบนัสประจำปี</x-slot>
        <x-slot name="description">
            ตามบันทึก HR.009.01-2569: มาสายหักเป็นจำนวนเดือน · ใบเตือนเรื่องอื่นหักเป็น % · วันลารวมหักเป็นจำนวนเดือน — เป็นข้อมูลประกอบการพิจารณา ผู้บริหารตัดสินขั้นสุดท้าย
        </x-slot>
        <div style="overflow-x:auto">
            <table class="w-full text-sm" style="border-collapse:collapse;white-space:nowrap">
                <thead>
                    <tr>
                        <th style="{{ $th }}left">รหัส</th><th style="{{ $th }}left">ชื่อ-สกุล</th><th style="{{ $th }}left">หน่วยงาน</th>
                        <th style="{{ $th }}right">สายสะสม (นาที)</th><th style="{{ $th }}right">หักจากสาย (เดือน)</th>
                        <th style="{{ $th }}right">ใบเตือนอื่น (ใบ)</th><th style="{{ $th }}right">หักจากใบเตือน (%)</th>
                        <th style="{{ $th }}right">วันลารวม</th><th style="{{ $th }}right">หักจากวันลา (เดือน)</th>
                        <th style="{{ $th }}right">ลากิจไม่รับเงิน (วัน)</th>
                        <th style="{{ $th }}right">รวมหัก (เดือน)</th><th style="{{ $th }}right">รวมหัก (%)</th><th style="{{ $th }}left">ผล</th><th style="{{ $th }}left">เหตุผล</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($bonus as $row)
                        <tr>
                            <td style="{{ $td }}left">{{ $row['employee_code'] }}</td>
                            <td style="{{ $td }}left">{{ $row['name'] }}</td>
                            <td style="{{ $td }}left">{{ $row['department'] }}</td>
                            <td style="{{ $td }}right">{{ $row['late_minutes'] ?: '' }}</td>
                            <td style="{{ $td }}right">{{ $num($row['late_months']) }}</td>
                            <td style="{{ $td }}right">{{ $row['misconduct_count'] ?: '' }}</td>
                            <td style="{{ $td }}right">{{ $num($row['misconduct_percent']) }}</td>
                            <td style="{{ $td }}right">{{ $num($row['leave_days']) }}</td>
                            <td style="{{ $td }}right">{{ $num($row['leave_months']) }}</td>
                            <td style="{{ $td }}right">{{ $num($row['unpaid_days']) }}</td>
                            <td style="{{ $td }}right;font-weight:600">{{ $num($row['months']) }}</td>
                            <td style="{{ $td }}right;font-weight:600">{{ $num($row['percent']) }}</td>
                            <td style="{{ $td }}left">
                                @if ($row['void'])
                                    <x-filament::badge color="danger">ไม่พิจารณาโบนัส</x-filament::badge>
                                @elseif ($row['months'] > 0 || $row['percent'] > 0)
                                    <x-filament::badge color="warning">ถูกหัก</x-filament::badge>
                                @else
                                    <x-filament::badge color="success">ไม่ถูกหัก</x-filament::badge>
                                @endif
                            </td>
                            <td style="{{ $td }}left;white-space:normal;min-width:16rem">{{ implode(' · ', $row['notes']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="14" style="padding:1.5rem;text-align:center;opacity:.6">ไม่มีพนักงานในขอบเขตข้อมูล</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
