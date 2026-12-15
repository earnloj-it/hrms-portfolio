@extends('liff.layout')
@section('title', 'ปฏิทินวันหยุด')
{{-- แบบที่ผู้ใช้เลือก 12 ธ.ค. 2569 (docs/design/liff-holidays): วันหยุดถัดไป · รายเดือน (ตาราง + รายการ) · ทั้งปี — วาดครบ 12 เดือนจากเซิร์ฟเวอร์ สคริปต์แค่สลับเดือน/มุมมอง --}}
@push('head')<style>
    .next-up { display: flex; gap: 14px; align-items: center; border-color: #f0c4d4; background: linear-gradient(135deg, #fff 30%, var(--hr-pale)); }
    .next-up > div:first-child { flex: 1; min-width: 0; }
    .next-up small { display: block; font-size: .82rem; color: var(--hr-deep); }
    .next-up b { display: block; font-size: 1.12rem; font-weight: 600; line-height: 1.35; }
    .next-up span { font-size: .82rem; color: var(--ink-2); }
    .in { flex: none; min-width: 74px; padding: 8px 10px; border-radius: 16px; background: var(--hr); color: #fff; text-align: center; font-size: .78rem; line-height: 1.2; }
    .in b { font-size: 1.7rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .tabs button { flex: 1; width: auto; margin: 0; padding: 11px 10px; border: 0; border-radius: 999px; background: none; box-shadow: none; color: var(--ink-2); font-size: .88rem; font-weight: 400; }
    .tabs [aria-selected=true] { background: var(--hr); color: #fff; font-weight: 500; }
    #months, .month { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; }
    #months:not(.year) .month:not(.on), #months.year .grid, #months.year .month.empty, #months:not(.year) + .sum { display: none; }
    .head { display: flex; justify-content: space-between; align-items: center; padding-bottom: 10px; }
    .head button { width: auto; margin: 0; box-shadow: none; font-size: .85rem; font-weight: 500; }
    .head button:disabled { color: #b5afb1; }
    .cal i { background: none; }
    .cal .sun { color: #b5afb1; }
    .cal .trad { background: var(--hr); color: #fff; font-weight: 600; }
    .cal .pay { background: var(--warn-pale); color: #7c3a06; font-weight: 600; }
    .cal .now { outline: 2px solid var(--hr); outline-offset: -2px; }
    .days .row { justify-content: flex-start; align-items: center; gap: 12px; }
    .days .row.past { opacity: .5; }
    .days .row small { display: block; font-size: .8rem; color: var(--ink-3); }
    .date { flex: none; width: 46px; padding: 5px 0 6px; border-radius: 13px; background: var(--hr-pale); color: var(--hr-deep); text-align: center; font-size: .7rem; line-height: 1.15; }
    .date b { display: block; font-size: 1.15rem; font-weight: 600; font-variant-numeric: tabular-nums; }
    .date.pay { background: var(--warn-pale); color: #7c3a06; }
    .sum { display: grid; grid-template-columns: repeat(auto-fit, minmax(0, 1fr)); gap: 10px; order: -1; }
    .sum div { padding: 10px 12px; border-radius: 14px; background: var(--hr-pale); color: var(--hr-deep); font-size: .8rem; }
    .sum .pay { background: var(--warn-pale); color: #7c3a06; }
    .sum b { display: block; font-size: 1.3rem; font-weight: 600; color: var(--ink); }
    .wrap { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; }
</style>@endpush
@section('content')
    @php
        $be = $year + 543;
        $today = \Carbon\CarbonImmutable::today();
        $byMonth = $holidays->groupBy(fn ($h) => $h->date->month);
        $pay = $holidays->where('type', 'payday')->count();
        $step = fn (int $y, int $m) => route('liff.holidays', ['year' => $y, 'month' => $m]);
    @endphp
    @if ($next)
        <section class="next-up">
            <div>
                <small>วันหยุดถัดไป</small>
                <b>{{ $next['name'] }}</b>
                <span>{{ $range($next['from'], $next['to']) }} {{ $next['from']->year + 543 }}@if ($next['days'] > 1) <span style="white-space:nowrap">· หยุด {{ $next['days'] }} วัน</span>@endif</span>
            </div>
            <div class="in">@if ($next['in'])อีก<b>{{ $next['in'] }}</b>วัน@else<b>วันนี้</b>@endif</div>
        </section>
    @endif

    @if ($holidays->isEmpty())
        <section><p class="muted">ยังไม่มีวันหยุดของปี {{ $be }} ในระบบ กรุณาติดต่อฝ่ายบุคคล</p></section>
    @else
        <div class="tabs" role="tablist">
            <button type="button" role="tab" id="tabMonth" aria-selected="true">รายเดือน</button>
            <button type="button" role="tab" id="tabYear" aria-selected="false">ทั้งปี {{ $be }}</button>
        </div>
        <div class="wrap">
            <div id="months">
                @foreach (range(1, 12) as $m)
                    @php
                        $first = \Carbon\CarbonImmutable::create($year, $m, 1);
                        $mine = $byMonth->get($m, collect());
                        $name = $first->locale('th')->isoFormat('MMMM');
                    @endphp
                    <div @class(['month', 'on' => $m === $month, 'empty' => $mine->isEmpty()]) data-m="{{ $m }}">
                        <section class="grid">
                            <div class="head">
                                @if ($m > 1)<button type="button" class="back" data-go="{{ $m - 1 }}"><svg class="ic" aria-hidden="true"><use href="#i-back"/></svg>ก่อนหน้า</button>
                                @elseif ($hasPrev)<a class="back" href="{{ $step($year - 1, 12) }}"><svg class="ic" aria-hidden="true"><use href="#i-back"/></svg>ก่อนหน้า</a>
                                @else<button type="button" class="back" disabled><svg class="ic" aria-hidden="true"><use href="#i-back"/></svg>ก่อนหน้า</button>@endif
                                <b>{{ $name }} {{ $be }}</b>
                                @if ($m < 12)<button type="button" class="back next" data-go="{{ $m + 1 }}">ถัดไป<svg class="ic" aria-hidden="true"><use href="#i-go"/></svg></button>
                                @elseif ($hasNext)<a class="back next" href="{{ $step($year + 1, 1) }}">ถัดไป<svg class="ic" aria-hidden="true"><use href="#i-go"/></svg></a>
                                @else<button type="button" class="back next" disabled>ถัดไป<svg class="ic" aria-hidden="true"><use href="#i-go"/></svg></button>@endif
                            </div>
                            <div class="cal">
                                @foreach (['จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส', 'อา'] as $d)<span>{{ $d }}</span>@endforeach
                                @for ($i = 1; $i < $first->dayOfWeekIso; $i++)<i></i>@endfor
                                @for ($date = $first; $date->month === $m; $date = $date->addDay())
                                    @php($h = $mine->first(fn ($x) => $x->date->isSameDay($date)))
                                    <i @class(['trad' => $h && $h->type !== 'payday', 'pay' => $h?->type === 'payday', 'sun' => ! $h && $date->isSunday(), 'now' => $date->equalTo($today)]) @if ($h) aria-label="{{ $date->day }} {{ $h->name }}" @endif>{{ $date->day }}</i>
                                @endfor
                            </div>
                            <div class="legend">
                                <span><i style="background:var(--hr)"></i>วันหยุดประเพณี</span>
                                @if ($pay)<span><i style="background:var(--warn-pale);border:1px solid #efcf9f"></i>วันหยุดหลังจ่ายค่าแรง</span>@endif
                                <span><i style="border:2px solid var(--hr)"></i>วันนี้</span>
                            </div>
                        </section>
                        <section class="days">
                            <h2 style="display:flex;justify-content:space-between;align-items:baseline">{{ $name }} @if ($mine->isNotEmpty())<small>{{ $mine->count() }} วัน</small>@endif</h2>
                            @forelse ($mine as $h)
                                <div @class(['row', 'past' => $h->date->lt($today)])>
                                    <span @class(['date', 'pay' => $h->type === 'payday'])><b>{{ $h->date->day }}</b>{{ $thai($h->date, 'MMM') }}</span>
                                    <div>{{ $h->name }}<small>วัน{{ $thai($h->date, 'dddd') }}</small></div>
                                </div>
                            @empty
                                <p class="muted">เดือนนี้ไม่มีวันหยุดตามประกาศ</p>
                            @endforelse
                        </section>
                    </div>
                @endforeach
            </div>
            <div class="sum">
                <div><b>{{ $holidays->count() - $pay }} วัน</b>วันหยุดประเพณี</div>
                @if ($pay)<div class="pay"><b>{{ $pay }} วัน</b>วันหยุดหลังจ่ายค่าแรง</div>@endif
            </div>
        </div>
        <script>
            (() => {
                const months = document.getElementById('months'), tabs = [document.getElementById('tabMonth'), document.getElementById('tabYear')];
                months.addEventListener('click', (event) => {
                    const go = event.target.closest('[data-go]')?.dataset.go;
                    if (go) months.querySelectorAll('.month').forEach((el) => el.classList.toggle('on', el.dataset.m === go));
                });
                tabs.forEach((tab, year) => tab.addEventListener('click', () => {
                    months.classList.toggle('year', !! year);
                    tabs.forEach((t, i) => t.setAttribute('aria-selected', i === year));
                }));
            })();
        </script>
    @endif

    @if ($calendar)<p class="muted" style="text-align:center">ปฏิทิน{{ $calendar }}</p>@endif
@endsection
