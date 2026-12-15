<x-filament-panels::page>
    @php
        $grid = $this->view_mode !== 'bars';
        $days = $this->days();
        $groups = $this->groups();
        $count = $days->count();
        $summary = $this->summary();
        $agenda = $this->agenda();
        $number = fn (float $value) => rtrim(rtrim(number_format($value, 1), '0'), '.');
        $canEdit = $this->canEditHolidays();
        $canAdd = $this->canAddHolidays();
        $holidayMonths = $this->holidayMonths();
        $holidayTotal = $holidayMonths->flatten(1)->count();
        $holidaySplit = $holidayMonths->flatten(1)->whereNotNull('calendar')->isNotEmpty()
            ? 'สำนักงาน '.$holidayMonths->flatten(1)->where('calendar', '!==', 'site')->count().' · ไซต์งาน '.$holidayMonths->flatten(1)->where('calendar', '!==', 'office')->count().' วัน'
            : null;
        $moves = $this->holidayMoves();
        $yearBe = $this->start()->year + 543;
        $monthNames = \App\Models\PayPeriod::THAI_MONTHS;
    @endphp

    <div class="pb-tl pb-cal pb-lc" style="--days:{{ $count }};--total-col:64px">
        <div class="pb-lc-bar">
            <x-date-nav mode="month" model="month" :value="$this->month" large />

            <div class="pb-lc-filters">
                <select wire:model.live="department" aria-label="กรองตามหน่วยงาน">
                    <option value="">ทุกหน่วยงาน</option>
                    @foreach ($this->departmentOptions() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
                <select wire:model.live="type" aria-label="กรองตามประเภทลา">
                    <option value="">ทุกประเภทลา</option>
                    @foreach ($this->typeOptions() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
                <div class="pb-lc-seg" role="group" aria-label="รูปแบบการแสดง">
                    <button type="button" wire:click="$set('view_mode', 'grid')" aria-pressed="{{ $grid ? 'true' : 'false' }}">ปฏิทิน</button>
                    <button type="button" wire:click="$set('view_mode', 'bars')" aria-pressed="{{ $grid ? 'false' : 'true' }}">แท่งรายคน</button>
                </div>
            </div>
        </div>

        <div class="pb-lc-sum" wire:loading.class="is-loading">
            <p>
                @if ($summary['people'] === 0)
                    เดือนนี้ยังไม่มีใครลา
                @else
                    เดือนนี้ลา <b>{{ $summary['people'] }}</b> คน · รวม <b>{{ $number($summary['days']) }}</b> วัน
                    @if ($summary['pending'] > 0)· <span class="is-pending">รออนุมัติ <b>{{ $summary['pending'] }}</b> ใบ</span>@endif
                @endif
            </p>
            @if ($summary['today'] !== null)
                <p class="pb-lc-now">
                    <i aria-hidden="true"></i>
                    @if ($summary['today']->isEmpty())
                        <b>วันนี้</b> ไม่มีใครลา
                    @else
                        <b>วันนี้</b> ลา {{ $summary['today']->count() }} คน —
                        @foreach ($summary['today'] as $entry)
                            @if ($entry['url'])<a href="{{ $entry['url'] }}">{{ $entry['name'] }}</a>@else<span>{{ $entry['name'] }}</span>@endif{{ $loop->last ? '' : ', ' }}
                        @endforeach
                    @endif
                </p>
            @endif
        </div>

        <div class="pb-lc-split">
        <div class="pb-lc-main">
        @if ($grid)
            <div class="pb-month" role="table" aria-label="ปฏิทินลา {{ \App\Support\ThaiDate::label('month', $this->start()->format('Y-m')) }}" wire:loading.class="is-loading">
                <div class="pb-month-head" role="row">
                    @foreach (['จันทร์' => 'จ.', 'อังคาร' => 'อ.', 'พุธ' => 'พ.', 'พฤหัสบดี' => 'พฤ.', 'ศุกร์' => 'ศ.', 'เสาร์' => 'ส.', 'อาทิตย์' => 'อา.'] as $dow => $short)
                        <div class="pb-month-dow {{ $loop->last ? 'is-off' : '' }}" role="columnheader" aria-label="{{ $dow }}"><span>{{ $dow }}</span><abbr>{{ $short }}</abbr></div>
                    @endforeach
                </div>

                @foreach ($this->weeks() as $week)
                    <div class="pb-month-week" role="row">
                        @foreach ($week as $day)
                            @php
                                $people = $day['entries']->count();
                                $waiting = $day['entries']->where('status', 'pending')->count();
                                $tone = $waiting ? 'is-pending' : ($people && $day['entries']->where('paid', true)->isEmpty() ? 'is-unpaid' : '');
                                // เกิน 5 คน: โชว์ 4 คนแรก ที่เหลือพับไว้ใต้ "อีก n คน" — ช่องวันไม่ยืดจนเดือนเสียรูป
                                $shown = $people > 5 ? $day['entries']->take(4) : $day['entries'];
                                $more = $day['entries']->slice($shown->count());
                            @endphp
                            <div class="pb-month-day {{ $day['in_month'] ? '' : 'is-outside' }} {{ $day['off'] ? 'is-off' : '' }} {{ $day['holiday'] ? 'is-hol' : '' }} {{ $day['today'] ? 'is-today' : '' }} {{ $people ? 'has-leave' : '' }}"
                                 role="cell" aria-label="{{ $day['label'] }}{{ $day['holiday'] ? ' '.$day['holiday'] : '' }}{{ $people ? " ลา {$people} คน" : '' }}{{ $waiting ? " รออนุมัติ {$waiting}" : '' }}">
                                @php $dayMoves = $day['in_month'] ? $day['moves'] : collect(); @endphp
                                <div class="pb-month-num">
                                    <b aria-hidden="true">{{ $day['date']->day }}</b>
                                    @if ($people && $day['in_month'])
                                        <span class="pb-month-count" aria-hidden="true">{{ $people }} คน</span>
                                        <a class="pb-month-jump {{ $tone }}" href="#lc-{{ $day['date']->toDateString() }}" aria-label="ดูรายชื่อ {{ $day['label'] }} ลา {{ $people }} คน">{{ $people }}</a>
                                    @endif
                                </div>
                                @if ($day['holiday'])
                                    @if ($canEdit)
                                        <button type="button" class="pb-month-hol" wire:click="mountAction('editHoliday', { id: {{ $day['holiday_id'] }} })" title="{{ $day['holiday'] }} — กดเพื่อแก้ไข">{{ $day['holiday'] }}</button>
                                    @else
                                        <span class="pb-month-hol" title="{{ $day['holiday'] }}">{{ $day['holiday'] }}</span>
                                    @endif
                                @endif
                                @foreach ($dayMoves as $move)
                                    <span class="pb-month-move" title="{{ $move['label'] }} {{ $move['count'] }} คน">{{ $move['label'] }} <b>{{ $move['count'] }} คน</b></span>
                                @endforeach
                                @foreach ($shown as $entry)
                                    @include('filament.pages.partials.leave-chip', ['entry' => $entry])
                                @endforeach
                                @if ($more->isNotEmpty())
                                    <details class="pb-month-more">
                                        <summary>อีก {{ $more->count() }} คน</summary>
                                        @foreach ($more as $entry)
                                            @include('filament.pages.partials.leave-chip', ['entry' => $entry])
                                        @endforeach
                                    </details>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>

            {{-- จอแคบ: ตารางเดือนย่อเหลือตัวเลขจำนวนคน แล้วอ่านรายชื่อเป็นรายวันด้านล่าง (แตะช่องวัน = เลื่อนมาที่วันนั้น) --}}
            <div class="pb-lc-agenda" wire:loading.class="is-loading">
                @forelse ($agenda as $day)
                    <section id="lc-{{ $day['date']->toDateString() }}" class="pb-lc-agenda-day {{ $day['today'] ? 'is-today' : '' }} {{ $day['off'] ? 'is-off' : '' }}">
                        <h3>
                            {{ $day['label'] }}
                            @if ($day['today'])<em>วันนี้</em>@endif
                            @if ($day['holiday'])<small>{{ $day['holiday'] }}</small>@endif
                            @if ($day['entries']->isNotEmpty())<span>{{ $day['entries']->count() }} คน</span>@endif
                        </h3>
                        @foreach ($day['moves'] as $move)
                            <p class="pb-month-move">{{ $move['label'] }} <b>{{ $move['count'] }} คน</b></p>
                        @endforeach
                        @foreach ($day['entries'] as $entry)
                            @include('filament.pages.partials.leave-chip', ['entry' => $entry])
                        @endforeach
                    </section>
                @empty
                    <div class="pb-empty is-small">
                        <span class="pb-empty-mascot" aria-hidden="true"></span>
                        <p><b>เดือนนี้ยังไม่มีใครลา</b><br>ใบลาที่อนุมัติแล้วและที่รออนุมัติจะขึ้นในปฏิทินนี้</p>
                    </div>
                @endforelse
            </div>
        @elseif ($groups->isEmpty())
            <div class="pb-empty">
                <span class="pb-empty-mascot" aria-hidden="true"></span>
                <p><b>เดือนนี้ยังไม่มีใครลา</b><br>ใบลาที่อนุมัติแล้วและที่รออนุมัติจะขึ้นเป็นแท่งที่นี่</p>
            </div>
        @else
            <div class="pb-cal-scroll">
                <div class="pb-cal-inner">
                    <div class="pb-tl-axis" aria-hidden="true">
                        <span></span>
                        <div class="pb-cal-days">
                            @foreach ($days as $d)
                                <span class="{{ $d['off'] ? 'is-off' : '' }} {{ $d['today'] ? 'is-today' : '' }}"><small>{{ $d['dow'] }}</small>{{ $d['day'] }}</span>
                            @endforeach
                        </div>
                        <span style="text-align:right">วันลา</span>
                    </div>

                    @foreach ($groups as $name => $rows)
                        <div class="pb-tl-group">{{ $name }}</div>
                        @foreach ($rows as $row)
                            <div class="pb-tl-row">
                                <div class="pb-tl-who">{{ $row['employee']?->full_name }}<small>{{ $row['employee']?->employee_code }}</small></div>
                                <div class="pb-cal-track">
                                    @foreach ($days as $d)
                                        @if ($d['off'])<i class="pb-cal-off" style="left:{{ ($d['day'] - 1) / $count * 100 }}%"></i>@endif
                                        @if ($d['today'])<i class="pb-cal-today" style="left:{{ ($d['day'] - 0.5) / $count * 100 }}%"></i>@endif
                                    @endforeach
                                    @foreach ($row['bars'] as $bar)
                                        <div class="pb-cal-bar is-{{ $bar['status'] }} {{ $bar['paid'] ? '' : 'is-unpaid' }}" style="left:{{ $bar['left'] }}%;width:{{ $bar['width'] }}%"
                                             title="{{ $bar['label'] }}" role="img" aria-label="{{ $bar['label'] }}"></div>
                                    @endforeach
                                </div>
                                <div class="pb-tl-total is-info">{{ $number($row['days']) ?: '—' }}</div>
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </div>
        @endif
        </div>

        @include('filament.pages.partials.holiday-panel')
        </div>

        <div class="pb-tl-legend">
            <span><i class="pb-lc-key"></i>ลาได้รับค่าจ้าง</span>
            <span><i class="pb-lc-key is-unpaid"></i>ลาไม่รับค่าจ้าง</span>
            <span><i class="pb-lc-key is-pending"></i>รออนุมัติ</span>
            @if ($grid)<span><i class="pb-lc-key is-am"></i>ครึ่งวัน (ระบายครึ่งเช้า/บ่าย)</span>@endif
            <span><i class="pb-lc-key is-hol"></i>วันหยุดบริษัท / นักขัตฤกษ์</span>
            @if ($moves->isNotEmpty())<span><i class="pb-lc-key is-move"></i>ย้ายวันหยุด (บางคน)</span>@endif
            <span><i style="background:var(--pb-shift)"></i>วันอาทิตย์</span>
            @if ($grid)<span class="pb-lc-hint">กดที่ชื่อเพื่อดูสถิติและประวัติการลาของคนนั้น</span>@endif
        </div>
    </div>
</x-filament-panels::page>
