<x-filament-panels::page>
    @php
        $isPerson = $this->person !== '';
        $isCycle = $this->mode === 'cycle';
        $day = $this->day();
        [$cycleFrom, $cycleTo] = $this->cycleRange();
        $short = fn ($date) => $date->locale('th')->isoFormat('D MMM');
        $hm = \App\Support\TimeBar::hhmm(...);
        $number = fn (float $v) => rtrim(rtrim(number_format($v, 2), '0'), '.');
        $otLabel = \App\Models\PayPeriod::THAI_MONTHS[$this->periodStart()->month];
    @endphp

    <div class="pb-tt" @if (! $isPerson && ! $isCycle && $day->isToday()) wire:poll.120s @endif>
        <div class="pb-lc-bar">
            @if ($isPerson)
                <button type="button" class="pb-link-btn" wire:click="$set('person', '')">‹ กลับ{{ $isCycle ? 'ทั้งรอบ' : 'รายวัน' }}</button>
            @else
                <div class="pb-lc-seg" role="group" aria-label="รูปแบบการแสดง">
                    <button type="button" wire:click="setMode('day')" aria-pressed="{{ $isCycle ? 'false' : 'true' }}">รายวัน</button>
                    <button type="button" wire:click="setMode('cycle')" aria-pressed="{{ $isCycle ? 'true' : 'false' }}">ทั้งรอบ {{ $cycleFrom->day }}–{{ $cycleTo->day }}</button>
                </div>
            @endif

            <div class="pb-lc-filters">
                @unless ($isPerson)
                    <select wire:model.live="department" aria-label="กรองตามหน่วยงาน">
                        <option value="">ทุกหน่วยงาน</option>
                        @foreach ($this->departmentOptions() as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                @endunless
                @if ($isPerson || $isCycle)
                    <x-date-nav wire:key="nav-period" mode="month" model="period" :value="$this->period" prefix="รอบ" :note="$short($cycleFrom).' – '.$short($cycleTo)" :current="$this->currentPeriod()" :max="$this->currentPeriod()" />
                @else
                    <x-date-nav wire:key="nav-day" mode="day" model="date" :value="$this->date" :max="now()->toDateString()" />
                @endif
            </div>
        </div>

        @if ($isPerson)
            @php $row = $this->personSheet(); @endphp
            @if (! $row)
                <div class="pb-panel pb-empty"><p><b>{{ $this->personName() ? $this->personName().' ไม่มีข้อมูลในรอบนี้' : 'ไม่พบพนักงานในความดูแลของคุณ' }}</b></p></div>
            @else
                <div class="pb-tt-person">
                    <h2>{{ $row['name'] }}</h2>
                    <p>{{ $row['employee']->employee_code }} · {{ $row['department'] }}@if ($row['shift']) · กะ {{ substr($row['shift']->start_time, 0, 5) }}–{{ substr($row['shift']->end_time, 0, 5) }}@endif
                        @if ($url = $this->employeeUrl($row['employee']->id)) · <a href="{{ $url }}">สถิติการลาและใบเตือน</a>@endif</p>
                </div>
                @include('filament.pages.partials.person-cycle', ['row' => $row, 'otLabel' => $otLabel, 'dayUrl' => null])
            @endif
        @else
            @php $sheet = $isCycle ? $this->cycleSheet() : $this->daySheet(); @endphp
            <div class="pb-tt-tabs" role="group" aria-label="กรองรายการ">
                @foreach ($sheet['tabs'] as $key => $item)
                    <button type="button" wire:click="$set('tab', '{{ $key }}')" aria-pressed="{{ $this->tab === (string) $key ? 'true' : 'false' }}">{{ $item['label'] }} <b>{{ $item['count'] }}</b></button>
                @endforeach
            </div>

            @if ($sheet['count'] === 0)
                <div class="pb-panel pb-empty">
                    <span class="pb-empty-mascot" aria-hidden="true"></span>
                    @if ($this->tab !== '')
                        <p><b>ไม่มีรายการในกลุ่มนี้</b><br>กดแท็บ "ทั้งหมด" เพื่อดูทุกคน</p>
                    @else
                        <p><b>ยังไม่มีพนักงานที่มีรหัสลงเวลาในความดูแลของคุณ</b><br>ตั้ง "รหัสบนเครื่องสแกน (PIN)" ในทะเบียนพนักงาน แล้วเวลาจะขึ้นที่นี่</p>
                    @endif
                </div>
            @elseif ($isCycle)
                <div class="pb-tt-panel" wire:loading.class="is-loading">
                    <table class="pb-tt-table is-cycle">
                        <thead><tr><th>ชื่อ</th><th class="r">วันที่มา</th><th class="r">สาย</th><th class="r">สแกนไม่ครบ</th><th class="r">ไม่มีสแกน</th><th class="r">ลา</th><th class="r">OT ตามสแกน</th><th class="r">OT อนุมัติ</th><th>ต้องตรวจ</th></tr></thead>
                        <tbody>
                            @foreach ($sheet['rows']->sortByDesc(fn ($r) => [$r['sum']['check'], $r['sum']['came'] > 0, $r['sum']['late']]) as $row)
                                @php $s = $row['sum']; @endphp
                                <tr class="{{ $s['unused'] && ! $s['came'] ? 'is-dim' : '' }}" wire:key="cy-{{ $row['employee']->id }}">
                                    <th scope="row"><button type="button" class="pb-tt-name" wire:click="openPerson({{ $row['employee']->id }})">{{ $row['name'] }}</button><small>{{ $row['employee']->employee_code }} · {{ $row['department'] }}</small></th>
                                    <td class="r" data-label="วันที่มา">{{ $s['came'] }}</td>
                                    <td class="r {{ $s['late'] ? 'is-late' : 'is-nil' }}" data-label="สาย">@if ($s['late']){{ $s['late'] }} นาที<small>{{ $s['late_count'] }} ครั้ง</small>@else–@endif</td>
                                    <td class="r {{ $s['part'] ? 'is-late' : 'is-nil' }}" data-label="สแกนไม่ครบ">{{ $s['part'] ? $s['part'].' วัน' : '–' }}</td>
                                    <td class="r {{ $s['none'] ? 'is-none' : 'is-nil' }}" data-label="ไม่มีสแกน">{{ $s['none'] ? $s['none'].' วัน' : '–' }}</td>
                                    <td class="r {{ $s['leave'] ? 'is-leave' : 'is-nil' }}" data-label="ลา">{{ $s['leave'] ? $number($s['leave']).' วัน' : '–' }}</td>
                                    <td class="r {{ $s['ot'] ? 'is-ot' : 'is-nil' }}" data-label="OT ตามสแกน">@if ($s['ot']){{ $hm($s['ot']) }}<small>{{ $s['ot_days'] }} วัน{{ $s['ot_unrequested'] ? ' · ไม่มีใบขอ '.$s['ot_unrequested'] : '' }}</small>@else–@endif</td>
                                    <td class="r {{ $s['ot_approved'] ? 'is-ot' : 'is-nil' }}" data-label="OT อนุมัติ">{{ $s['ot_approved'] ? $hm($s['ot_approved']) : '–' }}</td>
                                    <td data-label="ต้องตรวจ"><span class="pb-tt-st {{ $s['none'] ? 'is-none' : ($s['part'] ? 'is-part' : ($s['unused'] ? 'is-unused' : 'is-ok')) }}"><i aria-hidden="true"></i>{{ $s['check'] ? $s['check'].' วัน' : ($s['unused'] ? 'ไม่ได้ใช้เครื่องสแกน' : 'เรียบร้อย') }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="pb-tt-panel" wire:loading.class="is-loading">
                    <table class="pb-tt-table">
                        <thead><tr><th>ชื่อ</th><th class="c">เข้า</th><th class="c">พักเที่ยง</th><th class="c">ออก</th><th class="r">สาย</th><th class="r">OT ตามสแกน</th><th>ใบขอ OT</th><th>สถานะ</th></tr></thead>
                        @foreach ($sheet['groups'] as $name => $rows)
                            <tbody wire:key="g-{{ md5($name) }}">
                                <tr class="is-group"><th colspan="8" scope="rowgroup">{{ $name }} <small>{{ $rows->count() }} คน</small></th></tr>
                                @foreach ($rows as $row)
                                    <tr class="{{ in_array($row['d']['status'], ['off', 'nodata', 'notyet', 'unused']) ? 'is-dim' : '' }}" wire:key="d-{{ $row['employee']->id }}">
                                        <th scope="row"><button type="button" class="pb-tt-name" wire:click="openPerson({{ $row['employee']->id }})" title="ดูเวลาทั้งรอบของคนนี้">{{ $row['name'] }}</button><small>{{ $row['employee']->employee_code }}</small></th>
                                        @include('filament.pages.partials.scan-cells', ['d' => $row['d']])
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
            @endif
        @endif

        <p class="pb-tt-help">
            @if ($isCycle || $isPerson)
                สาย/ลา/สแกน นับตามรอบ {{ $short($cycleFrom) }} – {{ $short($cycleTo) }} · OT นับเดือน{{ $otLabel }} (วันที่ 1 – สิ้นเดือน) · นาทีสายปี 2569 ใช้ผลของ LegacyHR ส่วนรายวันคิดจากสแกนแรก จึงอาจต่างกันเล็กน้อย<br>
            @else
                กดชื่อเพื่อดูเวลาทั้งรอบของคนนั้น ·
            @endif
            <span class="pb-tt-miss">ไม่มี</span> = ควรมีสแกนแต่ไม่พบ (ขาดสแกนพักเที่ยงไม่นับเป็นต้องตาม) · "ไม่มีสแกน" ไม่ใช่ผลตัดสินว่าขาดงาน ·
            OT ตามสแกน = สแกนสุดท้ายหลังเวลาเลิกกะ ตั้งแต่ {{ (int) \App\Support\HrRules::value('ot_scan_min_minutes') }} นาที ไม่ปัดเศษ ไม่รวมมาวันหยุด; เงิน OT คิดจากใบขอที่อนุมัติเท่านั้น
        </p>
    </div>
</x-filament-panels::page>
