<x-filament-panels::page>
    @php
        $rows = $this->rows();
        $sum = fn (string $key) => $rows->sum(fn ($row) => $row['slip'][$key]);
        $line = fn (array $slip, array $codes) => collect($slip['lines'])->whereIn('code', $codes)->sum('amount');
        $otherIncome = fn (array $slip) => collect($slip['lines'])->where('side', 'income')->whereNotIn('code', ['salary', 'ot'])->sum('amount');
        // ช่องรายหักเรียงตามแผ่นเงินเดือนของบริษัท
        $groups = ['tax' => 'ภงด.', 'sso' => 'ปกส.', 'welfare' => 'กองทุนฯ', 'electric' => 'ค่าไฟ', 'material' => 'วัสดุ/บัตร', 'slf' => 'กยศ.', 'absence' => 'ขาด-ลา-สาย', 'loan' => 'ยืม/ประกัน', 'other' => 'อื่นๆ'];
        $money = fn ($v) => $v ? number_format($v, 2) : '–';
        $issued = $rows->where('slip.status', 'issued')->count();
        $missing = $rows->whereNull('slip.salary')->count();
        $default = $rows->filter(fn ($row) => in_array('ใช้เงินเดือนเริ่มต้น ยังไม่ใช่ตัวเลขจริง', $row['slip']['warnings'], true))->count();
    @endphp

    <div class="pb-tt">
        <div class="pb-lc-bar">
            <x-date-nav mode="month" model="month" :value="$this->month" large />
            <div class="pb-lc-sum">
                <p>{{ $rows->count() }} คน · ออกสลิปแล้ว <b>{{ $issued }}</b> · ร่าง <b>{{ $rows->count() - $issued }}</b></p>
                <p>รายรับ <b>{{ number_format($sum('income'), 2) }}</b> · รายหัก <b>{{ number_format($sum('deduction'), 2) }}</b> · สุทธิ <b>{{ number_format($sum('net'), 2) }}</b> บาท</p>
            </div>
        </div>

        @if ($default)<p class="pb-day-stale"><b>{{ $default }} คนยังใช้เงินเดือนเริ่มต้น</b> — ยังไม่ใช่ตัวเลขจริง แก้ที่หน้า พนักงาน › เงินเดือน ของแต่ละคน (กดชื่อในตาราง)</p>@endif
        @if ($missing)<p class="pb-day-stale"><b>{{ $missing }} คนยังไม่มีอัตราเงินเดือน</b> — ไม่มีสลิปจนกว่าจะใส่</p>@endif

        @if ($rows->isEmpty())
            <div class="pb-panel pb-empty"><span class="pb-empty-mascot" aria-hidden="true"></span><p><b>ไม่มีพนักงานในเดือนนี้</b></p></div>
        @else
            <div class="pb-tt-panel pb-reg" wire:loading.class="is-loading">
                <table class="pb-tt-table">
                    <thead><tr><th>ชื่อ</th><th class="r">เงินเดือน</th><th class="r">รับอื่น</th><th class="r">OT</th>@foreach ($groups as $label)<th class="r">{{ $label }}</th>@endforeach<th class="r">สุทธิ</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php $e = $row['employee']; $s = $row['slip']; $cut = \App\Support\Deductions::byGroup($s['lines']); @endphp
                            <tr class="{{ $s['salary'] === null ? 'is-dim' : '' }}" wire:key="pr-{{ $e->id }}">
                                <th scope="row"><a class="pb-tt-name" href="{{ $this->employeeUrl($e->id) }}">{{ $e->full_name }}</a><small>{{ $e->employee_code }} · {{ $e->department?->code }}</small></th>
                                <td class="r" data-label="เงินเดือน">{{ $money($line($s, ['salary'])) }}</td>
                                <td class="r {{ $otherIncome($s) ? '' : 'is-nil' }}" data-label="รับอื่น">{{ $money($otherIncome($s)) }}</td>
                                <td class="r {{ $line($s, ['ot']) ? '' : 'is-nil' }}" data-label="OT">{{ $money($line($s, ['ot'])) }}</td>
                                @foreach ($groups as $group => $label)
                                    <td class="r {{ $cut[$group] ? ($group === 'absence' ? 'is-late' : '') : 'is-nil' }}" data-label="{{ $label }}">{{ $money($cut[$group]) }}</td>
                                @endforeach
                                <td class="r" data-label="สุทธิ"><b>{{ $s['salary'] === null ? '–' : number_format($s['net'], 2) }}</b></td>
                                <td data-label="สถานะ"><span class="pb-tt-st {{ $s['status'] === 'issued' ? 'is-ok' : ($s['salary'] === null ? 'is-none' : 'is-part') }}"><i aria-hidden="true"></i>{{ $s['status'] === 'issued' ? 'ออกแล้ว' : ($s['salary'] === null ? 'ยังไม่มีอัตราเงินเดือน' : 'ร่าง'.(in_array('รายหักมากกว่ารายรับ', $s['warnings'], true) ? ' · รายหักมากกว่ารายรับ' : '')) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="pb-tt-help">
            สลิป "ร่าง" คำนวณสดจากข้อมูลปัจจุบัน · กด "ออกสลิปเดือนนี้" เพื่อให้ตัวเลขนิ่งและตัดยอด กยศ. / คืนเงินยืม / ประกันผลงาน ·
            เงินเดือนของเดือน, OT ที่อนุมัติวันที่ 1 – สิ้นเดือน, สาย/ลาไม่รับค่าจ้างตามรอบตัดยอด ·
            ใครหักรายการไหน และตัวเลขรายเดือน (ค่าไฟ วัสดุ/บัตร วันขาดงาน อื่นๆ) ตั้งที่ปุ่ม "รายการหักรายคน"
        </p>
    </div>
</x-filament-panels::page>
