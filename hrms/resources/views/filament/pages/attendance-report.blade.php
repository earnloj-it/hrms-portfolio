<x-filament-panels::page>
    @php
        $rows = $this->rows();
        $period = $this->period();
        $headings = \App\Services\AttendanceSummary::HEADINGS;
        $numeric = array_slice(array_keys($headings), 5);
        $select = 'pb-select';
    @endphp

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(14rem,1fr));gap:1rem">
        <div style="font-size:.85rem;font-weight:600">งวด
            <x-date-nav mode="month" model="month" :value="$this->month" :max="$this->currentMonth()" :current="$this->currentMonth()" class="is-block" />
        </div>
        <label style="font-size:.85rem;font-weight:600">หน่วยงาน
            <select wire:model.live="departmentId" class="{{ $select }}">
                <option value="">ทุกหน่วยงาน</option>
                @foreach ($this->departmentOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label style="font-size:.85rem;font-weight:600">ไซต์งาน
            <select wire:model.live="siteId" class="{{ $select }}">
                <option value="">ทุกไซต์</option>
                @foreach ($this->siteOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <div style="font-size:.85rem;align-self:end">
            สถานะงวด:
            @if ($period?->isLocked())
                <x-filament::badge color="danger">ล็อกแล้ว — ตัวเลขนิ่ง ส่งบัญชีได้</x-filament::badge>
            @else
                <x-filament::badge color="warning">ยังเปิดอยู่ — ตัวเลขอาจเปลี่ยน</x-filament::badge>
            @endif
        </div>
    </div>

    <p style="font-size:.85rem;opacity:.75;margin:0">{{ $this->rangeLabel() }}</p>

    <x-filament::section>
        <div style="overflow-x:auto">
            <table class="w-full text-sm" style="border-collapse:collapse;white-space:nowrap">
                <thead>
                    <tr>
                        @foreach ($headings as $key => $label)
                            @if ($key === 'workdays')<th style="padding:.5rem .75rem;border-bottom:1px solid rgba(128,128,128,.3);min-width:11rem">ภาพรวมงวด</th>@endif
                            <th style="padding:.5rem .75rem;border-bottom:1px solid rgba(128,128,128,.3);text-align:{{ in_array($key, $numeric) ? 'right' : 'left' }}">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            @foreach ($headings as $key => $label)
                                @if ($key === 'workdays')
                                    @php
                                        // แท่งสัดส่วนวันในงวด: มาปกติ / สาย / ลา / ขาด (ฐาน = วันทำงาน)
                                        $base = max(1, $row['workdays']);
                                        $ok = max(0, $row['present_days'] - $row['late_count']);
                                        $leave = $row['leave_paid_days'] + $row['leave_unpaid_days'];
                                        $parts = ['ok' => $ok, 'late' => $row['late_count'], 'leave' => $leave, 'missing' => $row['absent_days']];
                                    @endphp
                                    <td style="padding:.4rem .75rem;border-bottom:1px solid rgba(128,128,128,.15)">
                                        <div class="pb-people-bar" style="height:16px;min-width:10rem" role="img" aria-label="มาปกติ {{ $ok }} สาย {{ $row['late_count'] }} ลา {{ $leave }} ขาด {{ $row['absent_days'] }} จาก {{ $row['workdays'] }} วัน">
                                            @foreach ($parts as $type => $value)
                                                @if ($value > 0)<i class="is-{{ $type }}" style="flex:{{ $value }};min-width:6px;font-size:.66rem">{{ $value >= 3 ? rtrim(rtrim(number_format($value, 1), '0'), '.') : '' }}</i>@endif
                                            @endforeach
                                            @if (($rest = $base - array_sum($parts)) > 0)<i class="is-off" style="flex:{{ $rest }};min-width:4px"></i>@endif
                                        </div>
                                    </td>
                                @endif
                                <td style="padding:.4rem .75rem;border-bottom:1px solid rgba(128,128,128,.15);text-align:{{ in_array($key, $numeric) ? 'right' : 'left' }};font-variant-numeric:tabular-nums">
                                    {{ in_array($key, $numeric) ? ($row[$key] ?: '') : $row[$key] }}
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($headings) + 1 }}" style="padding:1.5rem;text-align:center;opacity:.6">ไม่มีข้อมูลในงวดนี้</td></tr>
                    @endforelse
                </tbody>
                @if ($rows->isNotEmpty())
                    <tfoot>
                        <tr style="font-weight:600">
                            <td colspan="6" style="padding:.5rem .75rem">รวม {{ $rows->count() }} คน</td>
                            @foreach ($numeric as $key)
                                <td style="padding:.5rem .75rem;text-align:right;font-variant-numeric:tabular-nums">{{ $rows->sum($key) ?: '' }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
