{{-- แผงวันหยุดประจำปีข้างปฏิทินลา: รายการของปีที่กำลังดู จัดตามเดือน (กดชื่อเดือน = ไปเดือนนั้น, กดวันหยุด = แก้ไข) + การย้ายวันหยุดรายคน --}}
<aside class="pb-hol" aria-label="วันหยุดประจำปี {{ $yearBe }}" x-data="{ all: false }" x-bind:class="{ 'is-all': all }" wire:loading.class="is-loading" wire:target="month, shiftYear, goMonth">
    <header class="pb-hol-head">
        <h2>วันหยุดประจำปี <small>{{ $holidaySplit ?? $holidayTotal.' วัน' }}</small></h2>
        <div>
            <span class="pb-hol-year">
                <button type="button" wire:click="shiftYear(-1)" aria-label="ปีก่อนหน้า"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></button>
                <b>{{ $yearBe }}</b>
                <button type="button" wire:click="shiftYear(1)" aria-label="ปีถัดไป"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
            </span>
            @if ($canAdd)
                <button type="button" class="pb-link-btn is-primary" wire:click="mountAction('addHoliday')">เพิ่มวันหยุด</button>
            @endif
        </div>
    </header>

    @if ($holidayMonths->isEmpty())
        <p class="pb-hol-none"><b>ปี {{ $yearBe }} ยังไม่ได้ตั้งวันหยุด</b>@if ($canAdd)<br>กด “เพิ่มวันหยุด” เพื่อเริ่มตั้งวันหยุดของปีนี้@endif</p>
    @else
        <div class="pb-hol-list">
            @foreach ($holidayMonths as $monthNumber => $rows)
                <section @class(['is-current' => $monthNumber === $this->start()->month])>
                    <h3><button type="button" wire:click="goMonth({{ $monthNumber }})" title="ไปที่{{ $monthNames[$monthNumber] }}">{{ $monthNames[$monthNumber] }}</button></h3>
                    <ul>
                        @foreach ($rows as $row)
                            @php $rowTitle = $row['name'].' · '.\App\Models\Holiday::TYPES[$row['type']].($row['calendar'] ? ' · เฉพาะ'.\App\Models\Holiday::CALENDARS[$row['calendar']] : ''); @endphp
                            <li wire:key="hol-{{ $row['id'] }}" @class(['is-past' => $row['past'], 'is-next' => $row['next']])>
                                @if ($canEdit)
                                    <button type="button" wire:click="mountAction('editHoliday', { id: {{ $row['id'] }} })" title="{{ $rowTitle }} — กดเพื่อแก้ไข">
                                @else
                                    <div title="{{ $rowTitle }}">
                                @endif
                                    <time datetime="{{ $row['date']->toDateString() }}">{{ $row['date']->locale('th')->minDayName }} <b>{{ $row['date']->day }}</b></time>
                                    <span>{{ $row['name'] }}</span>
                                    @if ($row['calendar'])<em>{{ $row['calendar'] === 'site' ? 'ไซต์' : 'สำนักงาน' }}</em>@elseif ($row['type'] === 'company')<em>บริษัท</em>@endif
                                @if ($canEdit)</button>@else</div>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    @endif

    @if ($moves->isNotEmpty() || $canEdit)
        <section class="pb-hol-moves">
            <h3>ย้ายวันหยุด <small>เฉพาะคนที่เลือก</small></h3>
            @if ($moves->isNotEmpty())
                <ul>
                    @foreach ($moves as $move)
                        @php $moveLabel = $this::shortDate($move->from_date).' → '.$this::shortDate($move->to_date); @endphp
                        <li wire:key="move-{{ $move->id }}">
                            @if ($canEdit)
                                <button type="button" wire:click="mountAction('editMove', { id: {{ $move->id }} })" title="{{ $moveLabel }} — กดเพื่อดูรายชื่อหรือแก้ไข">
                            @else
                                <div>
                            @endif
                                <span>{{ $moveLabel }}</span>
                                <em>{{ $move->employees_count }} คน</em>
                                @if ($move->note)<small>{{ $move->note }}</small>@endif
                            @if ($canEdit)</button>@else</div>@endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p>ให้บางคนมาทำงานวันหยุด แล้วไปหยุดวันอื่นแทน เช่น ทำงานเสาร์ที่ 5 แล้วหยุดจันทร์ที่ 28</p>
            @endif
            @if ($canEdit)
                <button type="button" class="pb-link-btn" wire:click="mountAction('moveHoliday')">ย้ายวันหยุด</button>
            @endif
        </section>
    @endif

    @if ($holidayTotal)
        <button type="button" class="pb-hol-toggle" x-on:click="all = ! all" x-text="all ? 'ดูเฉพาะเดือนนี้' : 'ดูวันหยุดทั้งปี {{ $yearBe }} ({{ $holidayTotal }} วัน)'">ดูวันหยุดทั้งปี {{ $yearBe }} ({{ $holidayTotal }} วัน)</button>
    @endif
</aside>
