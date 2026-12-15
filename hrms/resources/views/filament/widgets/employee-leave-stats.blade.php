<x-filament-widgets::widget>
    @php
        $rows = $this->leaveRows();
        $quota = $this->siteQuota();
        $num = fn ($value) => $value === null ? 'ไม่จำกัด' : rtrim(rtrim(number_format($value, 1), '0'), '.');
        $th = 'padding:.45rem .6rem;border-bottom:1px solid rgba(128,128,128,.3);text-align:';
        $td = 'padding:.4rem .6rem;border-bottom:1px solid rgba(128,128,128,.15);font-variant-numeric:tabular-nums;text-align:';
    @endphp

    <x-filament::section>
        <x-slot name="heading">สถิติการลา</x-slot>
        <x-slot name="afterHeader">
            <x-date-nav mode="year" model="year" :value="$this->year" :max="now()->addYear()->format('Y')" />{{-- ปีหน้า: ดูแผนโควตาวันหยุดไซต์งานที่ประกาศล่วงหน้า --}}
        </x-slot>

        <div class="pb-stat-row">
            <div class="pb-stat"><small>ลาไปแล้วทั้งปี</small><b>{{ $num($rows->where('shared', false)->sum('used')) }}</b> วัน</div>
            <div class="pb-stat"><small>รออนุมัติ</small><b>{{ $num($rows->where('shared', false)->sum('pending')) }}</b> วัน</div>
        </div>

        <div style="overflow-x:auto;margin-top:.75rem">
            <table class="w-full text-sm" style="border-collapse:collapse;white-space:nowrap">
                <thead>
                    <tr>
                        <th style="{{ $th }}left">ประเภทการลา</th>
                        <th style="{{ $th }}right">สิทธิ์ (วัน)</th><th style="{{ $th }}right">ใช้แล้ว</th>
                        <th style="{{ $th }}right">รออนุมัติ</th><th style="{{ $th }}right">คงเหลือ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td style="{{ $td }}left">{{ $row['name'] }}@if ($row['shared']) <small style="opacity:.6">(โควตาร่วม)</small>@endif @unless ($row['paid'])<small style="opacity:.6">· ไม่รับค่าจ้าง</small>@endunless</td>
                            <td style="{{ $td }}right">{{ $num($row['entitlement']) }}</td>
                            <td style="{{ $td }}right">{{ $num($row['used']) }}</td>
                            <td style="{{ $td }}right">{{ $num($row['pending']) }}</td>
                            <td style="{{ $td }}right;font-weight:600">{{ $row['entitlement'] === null ? '—' : $num($row['remaining']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="padding:1rem;text-align:center;opacity:.6">ปีนี้ยังไม่มีสิทธิ์ลาหรือประวัติการลา</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($quota->isNotEmpty())
            <p class="text-sm" style="margin-top:.75rem">
                <b>โควตาวันหยุดไซต์งาน {{ $quota->sum() }} วัน</b>
                <small style="opacity:.7">(รวมวันหยุดหลังจ่ายค่าแรง)</small><br>
                @foreach ($quota as $month => $days){{ \App\Support\ThaiDate::SHORT[$month] }} {{ $days }}@unless ($loop->last) · @endunless @endforeach
            </p>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
