<x-filament-widgets::widget>
    @php
        $board = $this->board();
        $t = $board['totals'];
        $todo = $this->todo();
        $people = $board['people'];
        $missing = $board['is_today'] ? 'ยังไม่สแกน' : 'ไม่มีสแกน';
        $labels = ['ontime' => 'มาตรงเวลา', 'late' => 'สาย', 'leave' => 'ลา', 'absent' => $missing, 'notyet' => $people->contains('wait', true) ? 'ยังไม่ถึงเวลา / รอข้อมูล' : 'ยังไม่ถึงเวลา', 'off' => 'วันหยุด'];
        $late = $people->where('status', 'late')->sortByDesc(fn ($p) => [$p['late'] ?? 0, $p['time']]);
        $absent = $people->where('status', 'absent')->sortBy('code')->groupBy('department')->sortKeys();
        $leave = $people->where('status', 'leave')->sortBy('code');
        $partial = $people->filter(fn ($p) => $p['leave'] && in_array($p['status'], ['ontime', 'late'], true))->sortBy('time');
        $dayName = $board['date']->locale('th')->isoFormat('dddd D MMMM').' '.($board['date']->year + 543);
    @endphp
    <div class="pb-team" wire:poll.120s>
        <div class="pb-day-top">
            <h2>{{ $board['is_today'] ? 'วันนี้ · ' : '' }}{{ $dayName }}</h2>
            <span class="pb-day-asof">
                @if ($board['source'] === 'legacyhr')
                    ข้อมูลสแกนนิ้วจาก LegacyHR {{ $board['is_today'] ? 'ดึงเมื่อ '.$board['as_of']->format('H:i').' น.' : 'ทั้งวัน' }}
                @else
                    ข้อมูลจากเครื่องสแกนและ GPS ณ {{ $board['as_of']->format('H:i') }} น.
                    @if ($board['synced_at']) · LegacyHR ดึงเมื่อ {{ $board['synced_at']->isToday() ? '' : $board['synced_at']->format('j/n').' ' }}{{ $board['synced_at']->format('H:i') }} น.@endif
                    · <a class="is-leave" href="{{ $this->timelineUrl() }}">ดูตารางเวลา</a>
                @endif
            </span>
        </div>

        @unless ($board['is_today'])
            <p class="pb-day-stale"><b>วันนี้ยังไม่มีข้อมูลสแกน</b> — กำลังแสดงของ{{ $dayName }}@if ($board['source'] === 'legacyhr') ระบบดึงข้อมูลจาก LegacyHR ทุกเช้าประมาณ 09:25 น.@endif</p>
        @endunless

        @if ($people->isEmpty())
            <div class="pb-panel pb-empty">
                <span class="pb-empty-mascot" aria-hidden="true"></span>
                <p><b>ยังไม่มีข้อมูลการสแกนของพนักงานในความดูแลของคุณ</b><br>ถ้าควรมี ให้ HR ตรวจหน่วยงานและผู้บังคับบัญชาในหน้าพนักงาน</p>
            </div>
        @else
            <div class="pb-panel">
                <div class="pb-day-head">
                    <p>มาแล้ว <b>{{ $t['came'] }}</b> คน</p>
                    <small>ต้องเข้างาน {{ $t['expected'] }} คน · หยุด {{ $t['off'] }} คน · พนักงานทั้งหมด {{ $t['active'] }} คน</small>
                </div>
                <div class="pb-day-bar" aria-hidden="true">
                    @foreach (['ontime', 'late', 'leave', 'absent', 'notyet'] as $key)
                        @if ($t[$key])<i class="is-{{ $key }}" style="flex:{{ $t[$key] }}"></i>@endif
                    @endforeach
                </div>
                <div class="pb-day-keys">
                    @foreach (['ontime', 'late', 'leave', 'absent', 'notyet'] as $key)
                        @if ($key !== 'notyet' || $t['notyet'])
                            <div><b class="is-{{ $key }}">{{ $t[$key] }}</b><span><i class="is-{{ $key }}" aria-hidden="true"></i>{{ $labels[$key] }}</span></div>
                        @endif
                    @endforeach
                </div>
                @foreach ($board['notes'] as $note)
                    <p class="pb-day-notes">{{ $note }}</p>
                @endforeach
            </div>

            <div class="pb-day-cols">
                <section class="pb-panel">
                    <h3><span class="is-late">สาย</span> {{ $late->count() }} คน @if ($late->count() > 1)<small>สายมากสุดอยู่บน</small>@endif</h3>
                    @forelse ($late as $p)
                        <div class="pb-day-row">
                            <div>@include('filament.widgets.partials.person-name', ['p' => $p])<small>{{ $p['department'] }}{{ $p['leave'] ? ' · มีใบ'.$p['leave'] : '' }}</small></div>
                            <em class="is-late">{{ $p['time'] }} น.@if ($p['late'])<small>สาย {{ $p['late'] }} นาที</small>@endif</em>
                        </div>
                    @empty
                        <p class="pb-day-none">ไม่มีคนมาสาย</p>
                    @endforelse
                </section>

                <section class="pb-panel">
                    <h3><span class="is-absent">{{ $missing }}</span> {{ $t['absent'] }} คน</h3>
                    @forelse ($absent as $department => $rows)
                        <h4>{{ $department }}</h4>
                        @foreach ($rows as $p)
                            <div class="pb-day-row"><div>@include('filament.widgets.partials.person-name', ['p' => $p])</div><em class="is-absent">{{ $p['code'] }}</em></div>
                        @endforeach
                    @empty
                        <p class="pb-day-none">ทุกคนที่ต้องเข้างานสแกนแล้วหรือมีใบลา</p>
                    @endforelse
                </section>

                <div class="pb-day-side">
                    <section class="pb-panel">
                        <h3><span class="is-leave">ลา</span> {{ $leave->count() }} คน</h3>
                        @forelse ($leave as $p)
                            <div class="pb-day-row"><div>@include('filament.widgets.partials.person-name', ['p' => $p])<small>{{ $p['department'] }}</small></div><em class="is-leave">{{ $p['leave'] ?? 'ลา' }}</em></div>
                        @empty
                            <p class="pb-day-none">ไม่มีคนลาทั้งวัน</p>
                        @endforelse
                        @if ($partial->isNotEmpty())
                            <h4>มีใบลา แต่สแกนเข้างานแล้ว</h4>
                            @foreach ($partial as $p)
                                <div class="pb-day-row"><div>@include('filament.widgets.partials.person-name', ['p' => $p])<small>{{ $p['leave'] }}</small></div><em>{{ $p['time'] }} น.</em></div>
                            @endforeach
                        @endif
                    </section>

                    <section class="pb-panel">
                        <h3>ต้องทำต่อ</h3>
                        @forelse ($todo as $item)
                            <a class="pb-todo" href="{{ $item['url'] }}"><span>{{ $item['label'] }}</span><b>{{ $item['count'] }}</b></a>
                        @empty
                            <p class="pb-day-none"><b>ไม่มีงานค้าง</b> คำขอทั้งหมดถูกจัดการแล้ว</p>
                        @endforelse
                    </section>
                </div>
            </div>

            <section class="pb-panel pb-day-depts">
                <h3>รายหน่วยงาน <small>กดหน่วยงานเพื่อดูรายชื่อและเวลาสแกนของทุกคน</small></h3>
                <div class="pb-day-drow is-head" aria-hidden="true"><span>หน่วยงาน</span><span>สัดส่วนคน</span><span>มา / ทั้งหมด</span><span>สาย</span><span>ลา</span><span>{{ $missing }}</span><span>คนแรกเข้า</span><span></span></div>
                @foreach ($board['departments'] as $row)
                    <details class="pb-day-dept" wire:key="dept-{{ md5($row['name']) }}" wire:ignore.self>
                        <summary class="pb-day-drow">
                            <span class="pb-day-dname">{{ $row['name'] }}</span>
                            <span class="pb-day-mini" aria-hidden="true">
                                @foreach (['ontime', 'late', 'leave', 'absent', 'notyet', 'off'] as $key)
                                    @if ($row[$key])<i class="is-{{ $key }}" style="flex:{{ $row[$key] }}"></i>@endif
                                @endforeach
                            </span>
                            <b class="pb-day-came">{{ $row['came'] }} / {{ $row['total'] }}</b>
                            @foreach (['late', 'leave', 'absent'] as $key)
                                <b class="{{ $row[$key] ? 'is-'.$key : 'is-zero' }}"><small>{{ $labels[$key] }} </small>{{ $row[$key] ?: '–' }}</b>
                            @endforeach
                            <span class="pb-day-first">{{ $row['first'] ? $row['first'].' น.' : '–' }}</span>
                            @svg('heroicon-m-chevron-down')
                        </summary>
                        <div class="pb-day-people">
                            @foreach ($row['people'] as $p)
                                <div class="pb-day-person is-{{ $p['status'] }}">
                                    <i class="is-{{ $p['status'] }}" aria-hidden="true"></i>
                                    <div>@include('filament.widgets.partials.person-name', ['p' => $p])</div>
                                    <span>{{ $p['status'] === 'leave' ? ($p['leave'] ?? 'ลา') : ($p['time'] ? $p['time'].($p['status'] === 'late' ? ' สาย' : '') : $labels[$p['status']]) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </section>
        @endif
    </div>
</x-filament-widgets::widget>
