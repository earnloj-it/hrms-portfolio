<x-filament-panels::page>
    @php
        $names = ['received' => 'ได้รับ', 'created' => 'เพิ่ม', 'moved' => 'ย้ายหน่วยงาน', 'resigned' => 'พ้นสภาพ', 'people' => 'คน', 'days' => 'วัน-คน', 'dates' => 'วัน', 'off' => 'วันหยุด', 'inserted' => 'สแกนใหม่',
            'documents' => 'ใบ', 'updated' => 'แก้', 'unchanged' => 'เหมือนเดิม', 'removed' => 'ลบ', 'leave_days' => 'วันลา', 'pending' => 'รออนุมัติ', 'late_minutes' => 'นาทีสาย', 'absent_days' => 'วันขาด'];
        $when = fn ($at) => \App\Support\ThaiDate::day(\Carbon\CarbonImmutable::parse($at)).' '.$at->format('H:i').' น.';
        $counts = fn ($run) => collect($run->counts ?? [])->map(fn ($value, $key) => ($names[$key] ?? $key).' '.number_format($value, is_float($value) ? 2 : 0))->implode(' · ');
    @endphp

    <p class="pb-tt-help">ระบบดึงข้อมูลจาก LegacyHR ทุกวันผ่านเครื่อง IT เพื่อใช้ช่วงเปลี่ยนผ่าน — ปิดได้ที่ <a class="is-leave" style="text-decoration:underline" href="{{ \App\Filament\Pages\CompanyRules::getUrl() }}">กฎบริษัท › ช่วงเปลี่ยนผ่านจาก LegacyHR</a></p>

    <div class="pb-tt pb-tt-panel">
        <table class="pb-tt-table">
            <thead><tr><th>ข้อมูล</th><th>ดึงล่าสุด</th><th>ช่วงข้อมูล</th><th>ผล</th><th>สถานะ</th></tr></thead>
            <tbody>
                @foreach ($this->latest() as $part => $run)
                    <tr>
                        <th scope="row">{{ \App\Legacyhr\SyncRun::PARTS[$part] }}</th>
                        @if ($run)
                            <td data-label="ดึงล่าสุด">{{ $when($run->created_at) }}</td>
                            <td data-label="ช่วงข้อมูล">{{ $run->from_date ? \App\Support\ThaiDate::label('range', ['from' => $run->from_date->toDateString(), 'until' => $run->to_date?->toDateString()]) : '–' }}</td>
                            <td data-label="ผล">{{ $counts($run) ?: '–' }}</td>
                            <td><span class="pb-tt-st {{ ! $run->ok ? 'is-none' : ($run->created_at->lt(now()->subHours(36)) ? 'is-part' : 'is-ok') }}"><i aria-hidden="true"></i>{{ ! $run->ok ? 'ล้มเหลว' : ($run->created_at->lt(now()->subHours(36)) ? 'ไม่ได้ดึงเกิน 1 วัน' : 'ปกติ') }}</span></td>
                        @else
                            <td class="is-nil">–</td><td class="is-nil">–</td><td class="is-nil">–</td><td><span class="pb-tt-st is-off"><i aria-hidden="true"></i>ยังไม่เคยดึง</span></td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <x-filament::section>
        <x-slot name="heading">เรื่องที่ HR ควรดู (14 วันล่าสุด)</x-slot>
        @forelse ($this->attention() as $run)
            <div class="pb-day-row"><div>{!! nl2br(e($run->message)) !!}<small>{{ \App\Legacyhr\SyncRun::PARTS[$run->part] }} · {{ $when($run->created_at) }}</small></div>@unless ($run->ok)<em class="is-none">ล้มเหลว</em>@endunless</div>
        @empty
            <p class="pb-day-none">ไม่มี</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
