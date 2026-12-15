<x-filament-widgets::widget>
    @php
        $queue = $this->queue();
        $period = $this->period();
        $upcoming = $this->upcoming();
        $tags = ['over' => 'เกินกำหนด', 'today' => 'วันนี้', 'ok' => 'ในกำหนด', 'off' => 'ยังไม่เปิดใช้', 'done' => 'เรียบร้อย'];
    @endphp
    <div class="pb-team pb-hr" wire:poll.120s>
        <div class="pb-day-top">
            <h2>งานวันนี้ของฝ่ายบุคคล</h2>
            <span class="pb-day-asof">กำหนดเวลา: ใบลาและใบบันทึกเวลา {{ static::SLA_HOURS }} ชม. ต่อลำดับ · OT ก่อน 16:30 น. ของวันทำ OT</span>
        </div>

        <div class="pb-panel">
            <div class="pb-day-head">
                <p>งานค้างรออนุมัติ <b>{{ $queue->count() }}</b> รายการ</p>
                <small><a class="is-leave" href="{{ \App\Filament\Pages\PendingWork::getUrl() }}">เปิดงานค้างทั้งหมด</a></small>
            </div>
            <div class="pb-day-keys">
                <div><b class="is-absent">{{ $queue->where('state', 'over')->count() }}</b><span>เกินกำหนด</span></div>
                <div><b class="is-late">{{ $queue->where('state', 'today')->count() }}</b><span>ครบกำหนดวันนี้</span></div>
                <div><b>{{ $queue->where('state', 'ok')->count() }}</b><span>อยู่ในกำหนด</span></div>
            </div>

            <h3 class="pb-hr-sub">ท่อเอกสารอนุมัติ <small>ใบลา ใบบันทึกเวลา คำขอ OT</small></h3>
            <div class="pb-hr-pipe">
                @foreach ($this->pipeline() as $box)
                    <div class="pb-hr-box is-{{ $box['state'] }}">
                        <span>{{ $box['label'] }}</span>
                        <b>{{ $box['count'] ?? '–' }}</b>
                        <small>{{ $box['note'] }}</small>
                    </div>
                @endforeach
            </div>

            <h3 class="pb-hr-sub">งานที่ต้องตรวจ</h3>
            <div class="pb-hr-cards">
                @foreach ($this->cards() as $card)
                    <a @if ($card['url']) href="{{ $card['url'] }}" @endif class="pb-hr-card is-{{ $card['state'] }}">
                        <span>{{ $card['label'] }}</span>
                        <b>{{ $card['count'] ?? '–' }}</b>
                        <small>{{ $card['note'] }}</small>
                        @if ($card['count'] || $card['state'] === 'off')<em>{{ $tags[$card['state']] }}</em>@endif
                    </a>
                @endforeach
            </div>
        </div>

        <div class="pb-hr-cols">
            <section class="pb-panel">
                <h3 class="pb-hr-sub">ปิดงวดเดือน{{ $period['label'] }} <small>ตัดงวด {{ $period['end']->format('j/n') }} · เหลือ {{ $period['days'] }} วัน</small></h3>
                <div class="pb-quota-track" aria-hidden="true"><i style="width:{{ $period['progress'] }}%"></i></div>
                @foreach ($period['steps'] as $i => $step)
                    <div class="pb-day-row is-{{ $step['state'] }}"><div>{{ $i + 1 }}. {{ $step['text'] }}</div><em>{{ $step['note'] }}</em></div>
                @endforeach
                @if ($period['url'])<p class="pb-day-notes"><a class="is-leave" href="{{ $period['url'] }}">ไปหน้างวดเวลา</a></p>@endif
            </section>

            <section class="pb-panel">
                <h3 class="pb-hr-sub">กำหนดการ 14 วันข้างหน้า</h3>
                @forelse ($upcoming as $item)
                    <div class="pb-day-row"><div>{{ $item['text'] }}</div><em>{{ $item['date']->locale('th')->isoFormat('D MMM') }}</em></div>
                @empty
                    <p class="pb-day-none">ไม่มีวันหยุด วันครบทดลองงาน หรือวันตัดงวดใน 14 วันนี้</p>
                @endforelse
                <p class="pb-day-notes">ใบอนุญาตทำงานแรงงานต่างด้าว · ตารางวันหยุดไซต์งาน · ลดหย่อนภาษีประจำปี — ยังไม่เปิดใช้</p>
            </section>
        </div>
    </div>
</x-filament-widgets::widget>
