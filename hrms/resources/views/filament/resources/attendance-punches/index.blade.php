@use('App\Filament\Resources\AttendancePunches\Pages\ListAttendancePunches')
@use('App\Filament\Resources\Employees\EmployeeResource')
<x-filament-panels::page>
    @php
        $rail = $this->rail();
        $counts = $this->groupCount();
        $current = $this->current();
        $searching = $this->searching();
        $rows = $this->visibleRows();
        $withDept = $this->showsDepartment();
        $tabs = $searching ? [] : $this->tabCounts();
        $sum = $this->summary();
        $groups = ['office' => 'สำนักงาน / ส่วนกลาง', 'project' => 'โครงการก่อสร้าง'];
        $total = $counts->sum();
        $none = $counts['none'] ?? 0;
        $unlinked = $counts['unlinked'] ?? 0;
        $selfie = $this->canSeeSelfie();
        $canOpen = auth()->user()->can('employee.view');
        $facts = implode(' · ', array_filter(["สแกนแล้ว {$sum['people']} คน", "{$sum['scans']} ครั้ง", $sum['missing'] ? "ไม่มีสแกน {$sum['missing']} คน" : null]));
    @endphp

    <div class="pb-emp pb-scan" @if ($this->isToday()) wire:poll.60s @endif>
        <div class="pb-scan-bar">
            <label class="pb-emp-search">
                <span>ค้นหาในวันนี้</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" wire:model.live.debounce.300ms="q" placeholder="ค้นหาชื่อ ชื่อเล่น รหัส หรือ PIN — ค้นทุกหน่วยงานของวันที่เลือก" autocomplete="off">
            </label>
            <x-date-nav wire:key="scan-day" mode="day" model="date" :value="$this->date" :max="now()->toDateString()" />
        </div>

        <div class="pb-emp-split">
            <nav class="pb-emp-rail" aria-label="หน่วยงาน">
                <button type="button" wire:click="pick('')" @class(['pb-emp-dept', 'is-on' => ! $searching && $this->department === '']) @if (! $searching && $this->department === '') aria-current="true" @endif>
                    <span>ทุกหน่วยงาน</span><i>{{ $total }}</i>
                </button>
                @foreach ($groups as $key => $label)
                    @continue(! $rail->has($key))
                    <h3>{{ $label }}</h3>
                    @foreach ($rail[$key] as $dept)
                        @php $on = ! $searching && $this->department === (string) $dept->id; @endphp
                        <button type="button" wire:key="dept-{{ $dept->id }}" wire:click="pick('{{ $dept->id }}')" @class(['pb-emp-dept', 'is-on' => $on]) @if ($on) aria-current="true" @endif title="{{ $dept->name }}">
                            <span>{{ $dept->short_name }}</span><i>{{ $counts[(string) $dept->id] ?? 0 }}</i>
                        </button>
                    @endforeach
                @endforeach
                @if ($none || $unlinked)
                    <h3>ต้องตรวจ</h3>
                    @if ($none)
                        <button type="button" wire:click="pick('none')" @class(['pb-emp-dept', 'is-on' => ! $searching && $this->department === 'none'])><span>ยังไม่ระบุหน่วยงาน</span><i>{{ $none }}</i></button>
                    @endif
                    @if ($unlinked)
                        <button type="button" wire:click="pick('unlinked')" @class(['pb-emp-dept', 'is-check', 'is-on' => ! $searching && $this->department === 'unlinked'])><span>PIN ยังไม่ผูกพนักงาน</span><i>{{ $unlinked }}</i></button>
                    @endif
                @endif
            </nav>

            <label class="pb-emp-pick">
                <span>หน่วยงาน</span>
                <select wire:model.live="department">
                    <option value="">ทุกหน่วยงาน ({{ $total }})</option>
                    @foreach ($groups as $key => $label)
                        @continue(! $rail->has($key))
                        <optgroup label="{{ $label }}">
                            @foreach ($rail[$key] as $dept)
                                <option value="{{ $dept->id }}">{{ $dept->short_name }} ({{ $counts[(string) $dept->id] ?? 0 }})</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                    @if ($none)<option value="none">ยังไม่ระบุหน่วยงาน ({{ $none }})</option>@endif
                    @if ($unlinked)<option value="unlinked">PIN ยังไม่ผูกพนักงาน ({{ $unlinked }})</option>@endif
                </select>
            </label>

            <section @class(['pb-emp-pane', 'has-dept' => $withDept]) wire:loading.class="is-loading" wire:target="pick, department, tab, q, date, clearSearch" aria-live="polite">
                <header class="pb-emp-head">
                    @if ($searching)
                        <h2>ผลการค้นหา “{{ trim($this->q) }}”<small>พบ {{ $rows->count() }} คน จากทุกหน่วยงาน · {{ \App\Support\ThaiDate::label('day', $this->date) }}</small></h2>
                        <div><button type="button" class="pb-link-btn" wire:click="clearSearch">ล้างการค้นหา</button></div>
                    @elseif ($current)
                        <h2>{{ $current->name }}<small>{{ $current->requires_scan ? $facts : "หน่วยงานนี้ไม่ต้องสแกนนิ้ว · {$facts}" }}</small></h2>
                    @elseif ($this->department === 'unlinked')
                        <h2>PIN ยังไม่ผูกพนักงาน<small>{{ $sum['people'] }} PIN · {{ $sum['scans'] }} ครั้ง — ใส่ PIN นี้ในช่อง "PIN สแกน" ของพนักงานเพื่อผูก</small></h2>
                    @elseif ($this->department === 'none')
                        <h2>ยังไม่ระบุหน่วยงาน<small>{{ $facts }}</small></h2>
                    @else
                        <h2>ทุกหน่วยงาน<small>{{ $facts }}</small></h2>
                    @endif
                </header>

                @if ($tabs)
                    <div class="pb-emp-tabs" role="group" aria-label="กรองรายการ">
                        @foreach ($tabs as $key => $count)
                            <button type="button" wire:click="$set('tab', '{{ $key }}')" @class(['is-on' => $this->tab === $key]) aria-pressed="{{ $this->tab === $key ? 'true' : 'false' }}">
                                {{ ListAttendancePunches::TABS[$key] }} <i>{{ $count }}</i>
                            </button>
                        @endforeach
                    </div>
                @endif

                @if ($rows->isEmpty())
                    <div class="pb-empty">
                        <span class="pb-empty-mascot" aria-hidden="true"></span>
                        @if ($searching)
                            <p><b>ไม่พบ “{{ trim($this->q) }}” ในวันนี้</b></p><p>ลองค้นด้วยชื่อเล่น รหัสพนักงาน หรือเปลี่ยนวันที่</p>
                        @elseif ($this->tab === 'all')
                            <p><b>ไม่มีการสแกนในวันนี้</b></p><p>{{ $this->isToday() ? 'ปีนี้ข้อมูลสแกนมาจาก LegacyHR ทุกเช้า — ของวันนี้จะเข้ามาพรุ่งนี้' : 'ลองเลื่อนไปวันก่อนหน้าหรือวันถัดไป' }}</p>
                        @else
                            <p><b>ไม่มีรายการในแท็บนี้</b></p>
                        @endif
                    </div>
                @else
                    <div class="pb-scan-row is-head" aria-hidden="true">
                        <span class="c-code">รหัส</span><span class="c-name">ชื่อ-สกุล</span>
                        @if ($withDept)<span class="c-dept">หน่วยงาน</span>@endif
                        <span class="c-times">เวลาสแกน</span><span class="c-n">ครั้ง</span><span class="c-dev">เครื่อง</span>
                    </div>
                    <ul class="pb-scan-list">
                        @foreach ($rows as $row)
                            @php
                                $person = $row['employee'];
                                $punches = $row['punches'];
                                $n = $punches->count();
                                $dept = $person?->department?->short_name;
                            @endphp
                            <li wire:key="{{ $this->date }}-{{ $row['key'] }}" x-data="{ open: false }" x-bind:class="{ 'is-open': open }">
                                <button type="button" class="pb-scan-row" x-on:click="open = ! open" x-bind:aria-expanded="open" @if (! $n) disabled @endif>
                                    <span class="c-code">{{ $person?->employee_code ?? 'PIN '.$row['pin'] }}</span>
                                    <span class="c-name">
                                        @if ($person)
                                            <b>{{ $person->full_name }}</b>@if ($person->nickname) <small>{{ $person->nickname }}</small>@endif
                                        @else
                                            <b class="is-check">ยังไม่ผูกกับพนักงาน</b>
                                        @endif
                                    </span>
                                    @if ($withDept)<span class="c-dept">{{ $dept ?? '–' }}</span>@endif
                                    <span class="c-times">
                                        @forelse ($punches as $punch)
                                            <time @class(['is-gps' => $punch->source === 'gps', 'is-flag' => filled($punch->flag_reason)]) datetime="{{ $punch->punched_at->toIso8601String() }}">{{ $punch->punched_at->format('H:i') }}@if ($punch->source === 'gps')<sup>GPS</sup>@endif</time>
                                        @empty
                                            <em>ไม่มีสแกน</em>
                                        @endforelse
                                    </span>
                                    <span @class(['c-n', 'is-odd' => $n % 2 === 1])>{{ $n ?: '' }}<span class="c-unit"> ครั้ง</span></span>
                                    <span class="c-dev">{{ $row['devices'] }}</span>
                                </button>
                                @if ($n)
                                    <div class="pb-scan-more" x-show="open" x-cloak>
                                        <table>
                                            <thead><tr><th scope="col">เวลา</th><th scope="col">ช่องทาง</th><th scope="col">เครื่อง / จุดลงเวลา</th><th scope="col">หมายเหตุ</th></tr></thead>
                                            <tbody>
                                                @foreach ($punches as $punch)
                                                    <tr>
                                                        <td>{{ $punch->punched_at->format('H:i:s') }}</td>
                                                        <td>{{ ListAttendancePunches::SOURCES[$punch->source] ?? $punch->source }}@if ($punch->verify_type !== null) · {{ ListAttendancePunches::VERIFY[(int) $punch->verify_type] ?? "แบบ {$punch->verify_type}" }}@endif</td>
                                                        <td>
                                                            {{ $punch->checkinLocation?->name ?? $this->deviceName($punch->device_sn) }}
                                                            @if ($punch->distance_m !== null) <small>ห่างจุด {{ $punch->distance_m }} ม. · ±{{ $punch->accuracy_m }} ม.</small>@endif
                                                            @if ($punch->latitude) <a href="https://www.google.com/maps?q={{ $punch->latitude }},{{ $punch->longitude }}" target="_blank" rel="noopener">แผนที่</a>@endif
                                                        </td>
                                                        <td>
                                                            @if (filled($punch->flag_reason))<b class="is-flag">น่าสงสัย: {{ $punch->flag_reason }}</b>@endif
                                                            @if ($selfie && $punch->selfie_path) <a href="{{ route('selfie.show', $punch) }}" target="_blank" rel="noopener">ดูรูป</a>@endif
                                                            <small>ถึง server {{ $punch->created_at?->format('d/m H:i') }}</small>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                        @if ($person && $canOpen && ! $person->trashed())
                                            <a class="pb-link-btn" href="{{ EmployeeResource::getUrl('time', ['record' => $person]) }}">เวลาทำงานของ {{ $person->nickname ?: $person->first_name }}</a>
                                        @elseif (! $person)
                                            <p>PIN {{ $row['pin'] }} ยังไม่ตรงกับพนักงานคนใด — เปิดพนักงานที่ใช้ PIN นี้ แล้วใส่ในช่อง "PIN สแกน"</p>
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</x-filament-panels::page>
