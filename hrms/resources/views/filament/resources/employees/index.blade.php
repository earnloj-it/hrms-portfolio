@use('App\Filament\Resources\Employees\EmployeeResource')
@use('App\Filament\Resources\Employees\Pages\ListEmployees')
@use('App\Models\Employee')
<x-filament-panels::page>
    @php
        $rail = $this->rail();
        $counts = $this->headcounts();
        $current = $this->current();
        $searching = $this->searching();
        $people = $this->people();
        $withDept = $this->showsDepartment();
        $tabs = $searching ? [] : $this->statusCounts();
        $groups = ['office' => 'สำนักงาน / ส่วนกลาง', 'project' => 'โครงการก่อสร้าง'];
        $total = $counts->sum();
        $none = $counts[''] ?? 0;
        $editUrl = $this->departmentEditUrl();
        $addUrl = $this->departmentCreateUrl();
        $tone = ['active' => 'is-ok', 'probation' => 'is-warn', 'resigned' => 'is-off'];
    @endphp

    <div class="pb-emp">
        <label class="pb-emp-search">
            <span class="sr-only">ค้นหาพนักงาน</span>
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" wire:model.live.debounce.300ms="q" placeholder="ค้นหาชื่อ ชื่อเล่น รหัส หรือตำแหน่ง — ค้นทุกหน่วยงาน" autocomplete="off">
        </label>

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
                        <button type="button" wire:key="dept-{{ $dept->id }}" wire:click="pick('{{ $dept->id }}')" @class(['pb-emp-dept', 'is-on' => $on, 'is-closed' => ! $dept->is_active]) @if ($on) aria-current="true" @endif title="{{ $dept->name }}">
                            <span>{{ $dept->short_name }}@unless ($dept->is_active) <small>ปิดแล้ว</small>@endunless</span><i>{{ $counts[(string) $dept->id] ?? 0 }}</i>
                        </button>
                    @endforeach
                @endforeach
                @if ($none)
                    <h3>อื่นๆ</h3>
                    <button type="button" wire:click="pick('none')" @class(['pb-emp-dept', 'is-on' => ! $searching && $this->department === 'none'])>
                        <span>ยังไม่ระบุหน่วยงาน</span><i>{{ $none }}</i>
                    </button>
                @endif
                @if ($addUrl)
                    <a class="pb-emp-add" href="{{ $addUrl }}">เพิ่มหน่วยงาน / โครงการใหม่</a>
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
                </select>
            </label>

            <section @class(['pb-emp-pane', 'has-dept' => $withDept]) wire:loading.class="is-loading" wire:target="pick, department, status, q, clearSearch" aria-live="polite">
                <header class="pb-emp-head">
                    @if ($searching)
                        <h2>ผลการค้นหา “{{ trim($this->q) }}”<small>พบ {{ $people->count() }} คน จากทุกหน่วยงาน ทุกสถานะ</small></h2>
                        <div><button type="button" class="pb-link-btn" wire:click="clearSearch">ล้างการค้นหา</button></div>
                    @elseif ($current)
                        <h2>{{ $current->name }}
                            <small>{{ $current->code }} · {{ $current->type === 'project' ? 'โครงการก่อสร้าง' : 'สำนักงาน / ส่วนกลาง' }}@unless ($current->requires_scan) · ไม่ต้องสแกนนิ้ว@endunless @unless ($current->is_active) · ปิดแล้ว@endunless</small>
                        </h2>
                        <div>
                            @if ($this->moveInAction->isVisible()){{ $this->moveInAction }}@endif
                            @if ($editUrl)<a class="pb-link-btn" href="{{ $editUrl }}">แก้ไขหน่วยงาน</a>@endif
                        </div>
                    @elseif ($this->department === 'none')
                        <h2>ยังไม่ระบุหน่วยงาน<small>เปิดข้อมูลพนักงานแล้วกดแก้ไขเพื่อระบุหน่วยงาน</small></h2>
                    @else
                        <h2>ทุกหน่วยงาน<small>{{ $rail->flatten(1)->count() }} หน่วยงาน · ยังทำงานอยู่ {{ $total }} คน</small></h2>
                    @endif
                </header>

                @if ($tabs)
                    <div class="pb-emp-tabs" role="group" aria-label="สถานะพนักงาน">
                        @foreach ($tabs as $key => $count)
                            <button type="button" wire:click="$set('status', '{{ $key }}')" @class(['is-on' => $this->status === $key]) @if ($this->status === $key) aria-pressed="true" @else aria-pressed="false" @endif>
                                {{ ListEmployees::STATUS_TABS[$key] }} <i>{{ $count }}</i>
                            </button>
                        @endforeach
                    </div>
                @endif

                @if ($people->isEmpty())
                    <div class="pb-empty">
                        <span class="pb-empty-mascot" aria-hidden="true"></span>
                        @if ($searching)
                            <p><b>ไม่พบ “{{ trim($this->q) }}”</b></p><p>ลองค้นด้วยชื่อเล่น รหัสพนักงาน หรือบางส่วนของชื่อ</p>
                        @elseif ($current && $this->status === 'working')
                            <p><b>ยังไม่มีคนในหน่วยงานนี้</b></p><p>@if ($this->canMove())กด “ย้ายคนเข้า” เพื่อย้ายพนักงานมาที่นี่@elseไม่มีพนักงานที่ยังทำงานอยู่@endif</p>
                        @else
                            <p><b>ไม่มีพนักงานในรายการนี้</b></p>
                        @endif
                    </div>
                @else
                    <div class="pb-emp-row is-head" aria-hidden="true">
                        <span class="c-code">รหัส</span><span class="c-name">ชื่อ-สกุล</span><span class="c-pos">ตำแหน่ง</span>
                        @if ($withDept)<span class="c-dept">หน่วยงาน</span>@endif
                        <span class="c-start">เริ่มงาน</span><span class="c-st">สถานะ</span>
                    </div>
                    <ul class="pb-emp-list">
                        @foreach ($people as $person)
                            @php
                                $deleted = $person->trashed();
                                $tenure = ListEmployees::tenure($person);
                                $position = $person->position?->name;
                                $dept = $person->department?->short_name;
                            @endphp
                            <li wire:key="emp-{{ $person->id }}">
                                <a class="pb-emp-row" href="{{ $this->personUrl($person) }}">
                                    <span class="c-code">{{ $person->employee_code }}</span>
                                    <span class="c-name">
                                        <b>{{ $person->full_name }}</b>@if ($person->nickname) <small>{{ $person->nickname }}</small>@endif
                                        @if ($person->employment_type !== 'monthly')<em>{{ Employee::TYPES[$person->employment_type] ?? $person->employment_type }}</em>@endif
                                    </span>
                                    <span class="c-pos">{{ $position ?? '–' }}</span>
                                    @if ($withDept)<span class="c-dept">{{ $dept ?? '–' }}</span>@endif
                                    <span class="c-start">{{ ListEmployees::date($person->start_date) ?: '–' }}@if ($tenure) <small>{{ $tenure }}</small>@endif</span>
                                    <span @class(['c-st', $deleted ? 'is-off' : ($tone[$person->status] ?? 'is-off')])>{{ $deleted ? 'ลบแล้ว' : (Employee::STATUSES[$person->status] ?? $person->status) }}</span>
                                    <span class="c-meta" aria-hidden="true">{{ implode(' · ', array_filter([$person->employee_code, $position, $withDept ? $dept : null])) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</x-filament-panels::page>
