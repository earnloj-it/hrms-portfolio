<x-filament-panels::page>
    @php
        $stats = $this->stats();
        $late = $stats->lateRanking();
        $bradford = $stats->bradford();
        $work = $stats->workload();
        $heavy = $work['rows']->where('state', '!=', 'ok');
        $histogram = $this->histogram($work['rows']);
        $cap = \App\Services\ExecutiveStats::OT_WEEK_CAP;
        $who = fn ($e) => e($e->full_name).'<small>'.e($e->department?->name).'</small>';
        $states = ['over' => 'เกินเพดาน', 'streak' => 'ไม่มีวันหยุด', 'near' => 'ใกล้เพดาน'];
        $often = $late->where('times', '>=', static::OFTEN_LATE)->count();
        $talk = $bradford->where('score', '>=', static::BRADFORD[0])->count();
    @endphp
    <div class="pb-team pb-exec">
        <div class="pb-stats">
            <div class="pb-stat is-{{ $often ? 'warn' : 'ok' }}"><span>มาสายบ่อย</span><b>{{ $often }} คน</b><small>สาย {{ static::OFTEN_LATE }} ครั้งขึ้นไปใน 3 เดือน</small></div>
            <div class="pb-stat is-{{ $talk ? 'warn' : 'ok' }}"><span>ลาไม่วางแผนสูง</span><b>{{ $talk }} คน</b><small>Bradford Factor ตั้งแต่ {{ static::BRADFORD[0] }}</small></div>
            <div class="pb-stat is-off"><span>เสี่ยงลาออกระดับสูง <em class="pb-tag is-off">ยังไม่เปิดใช้</em></span><b>–</b><small>รอข้อมูลครบก่อนคิดคะแนน</small></div>
            <div class="pb-stat is-{{ $heavy->where('state', 'over')->count() ? 'bad' : ($heavy->count() ? 'warn' : 'ok') }}"><span>ทำงานหนักเกินไป</span><b>{{ $heavy->count() }} คน</b><small>เกินเพดาน {{ $heavy->where('state', 'over')->count() }} · ใกล้เพดานหรือไม่มีวันหยุด {{ $heavy->where('state', '!=', 'over')->count() }}</small></div>
        </div>

        <div class="pb-hr-cols">
            <section class="pb-panel pb-scroll">
                <h3 class="pb-hr-sub">จัดอันดับมาสาย · 3 เดือนล่าสุด <small>ตามกฎ = ส่วนเกินอนุโลมรายเดือน (HR.008)</small></h3>
                <table class="pb-xtable">
                    <thead><tr><th>พนักงาน</th><th>ครั้ง</th><th>นาทีจริง</th><th>ตามกฎ</th><th>เทียบก่อน</th></tr></thead>
                    <tbody>
                        @forelse ($late->take(10) as $r)
                            <tr><th>{!! $who($r['employee']) !!}</th><td>{{ $r['times'] }}</td><td>{{ $r['minutes'] }}</td><td class="{{ $r['over'] ? 'is-warn' : '' }}">{{ $r['over'] }}</td>
                                <td class="{{ $r['change'] > 0 ? 'is-bad' : ($r['change'] < 0 ? 'is-ok' : '') }}">{{ $r['change'] > 0 ? '▲ '.$r['change'].' ครั้ง' : ($r['change'] < 0 ? '▼ '.abs($r['change']).' ครั้ง' : 'เท่าเดิม') }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="is-none">ไม่มีคนมาสายใน 3 เดือนล่าสุด</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
            <section class="pb-panel pb-scroll">
                <h3 class="pb-hr-sub">จัดอันดับลาไม่วางแผน · 52 สัปดาห์ <small>Bradford Factor = ครั้ง² × วัน · ≥ {{ static::BRADFORD[0] }} หัวหน้าพูดคุย · ≥ {{ static::BRADFORD[1] }} HR ร่วม</small></h3>
                <table class="pb-xtable">
                    <thead><tr><th>พนักงาน</th><th>ครั้ง</th><th>วัน</th><th>คะแนน</th></tr></thead>
                    <tbody>
                        @forelse ($bradford->take(10) as $r)
                            <tr><th>{!! $who($r['employee']) !!}</th><td>{{ $r['spells'] }}</td><td>{{ $r['days'] }}</td>
                                <td class="is-{{ $r['score'] >= static::BRADFORD[1] ? 'bad' : ($r['score'] >= static::BRADFORD[0] ? 'warn' : 'none') }}">{{ $r['score'] }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="is-none">ไม่มีการขาดงานหรือลาไม่วางแผนใน 52 สัปดาห์</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
        </div>

        <p class="pb-day-notes">"ขาดงาน" ในระบบ = วันทำงานที่ไม่มีสแกนและไม่มีใบลา — ถ้าพนักงานไปทำงานนอกจุดสแกนหรือลืมสแกนแล้วยังไม่ยื่นใบบันทึกเวลา คะแนนจะสูงกว่าความจริง</p>

        <section class="pb-panel pb-stat is-off" style="display:block">
            <h3 class="pb-hr-sub">กลุ่มเสี่ยงลาออก <small>ยังไม่เปิดใช้</small></h3>
            <p class="pb-day-none">คะแนนความเสี่ยงต้องใช้ข้อมูลที่ระบบยังไม่มี (การรับทราบประกาศ การร่วมกิจกรรม การนัดพูดคุย) จึงยังไม่คิดคะแนน</p>
        </section>

        <section class="pb-panel">
            <h3 class="pb-hr-sub">กลุ่มทำงานหนักเกินไป · 7 วันล่าสุดที่มีข้อมูล
                <small>@if ($work['to']){{ \App\Support\ThaiDate::day($work['from'], false) }} – {{ \App\Support\ThaiDate::day($work['to']) }} · @endif OT รวมวันหยุดเกิน {{ $cap }} ชม./สัปดาห์ · ทำงานติดต่อกันเกิน 6 วัน</small></h3>
            <div class="pb-hr-cols">
                <div>
                    <h4 class="pb-exec-h4">จำนวนคนตามชั่วโมง OT</h4>
                    @include('filament.pages.executive.bars', ['values' => $histogram, 'unit' => ' คน', 'label' => 'จำนวนคนตามชั่วโมง OT'])
                </div>
                <div>
                    @forelse ($heavy as $r)
                        <div class="pb-hbar is-{{ $r['state'] === 'over' ? 'bad' : 'warn' }} is-wide">
                            <span>{!! $who($r['employee']) !!}</span>
                            <div><i style="width:{{ min(100, $r['hours'] / ($cap * 1.25) * 100) }}%"></i><u style="left:80%"></u></div>
                            <b>{{ number_format($r['hours'], 1) }} ชม.<small>{{ $r['streak'] }} วันติด · {{ $states[$r['state']] }}</small></b>
                        </div>
                    @empty
                        <p class="pb-day-none">ไม่มีใครเกินหรือใกล้เพดาน OT และไม่มีใครทำงานติดต่อกันเกิน 6 วัน</p>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
</x-filament-panels::page>
