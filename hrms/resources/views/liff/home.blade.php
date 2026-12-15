@extends('liff.layout')
@section('title', 'หน้าแรก')
@push('head')
    <style>
        /* บัตรพนักงาน: ชมพูไล่ลงมาเป็นขาว — จุดเริ่มจางยึดจากขอบล่าง (ใต้บรรทัดตัวหนังสือขาว) ชื่อยาวกี่บรรทัดก็ยังอ่านชัด */
        .idcard { position: relative; padding: 36px 16px 16px; border: 0; border-radius: 24px; background: linear-gradient(180deg, #a3134b 0, var(--hr) calc(100% - 104px), #c41d5f calc(100% - 92px), #cb326f calc(100% - 80px), #d9558a calc(100% - 66px), #f0a3bf calc(100% - 30px), #fdeef3 100%); color: #fff; overflow: hidden; box-shadow: inset 0 0 0 1px rgba(194, 24, 91, .14), 0 18px 30px -18px rgba(142, 15, 65, .7), 0 2px 5px rgba(61, 10, 31, .14); }
        .idcard::before { content: ''; position: absolute; inset: 0; background: repeating-radial-gradient(circle at 104% -8%, transparent 0 15px, rgba(255, 255, 255, .075) 15px 16px); }
        .idcard::after { content: ''; position: absolute; top: 13px; left: 50%; width: 56px; height: 11px; translate: -50% 0; border-radius: 999px; background: var(--ground); box-shadow: inset 0 1px 2px rgba(61, 10, 31, .4); }
        .who { position: relative; display: flex; gap: 14px; align-items: center; }
        .who span { display: grid; place-items: center; flex: none; width: 58px; height: 58px; border: 1px solid rgba(255, 255, 255, .35); border-radius: 18px; background: rgba(255, 255, 255, .16); font-size: 1.5rem; font-weight: 600; }
        .who h1 { margin: 0; font-size: 1.22rem; font-weight: 600; line-height: 1.3; text-wrap: balance; }
        .who p { margin: 2px 0 0; font-size: .84rem; }
        .today { position: relative; margin-top: 16px; padding: 12px 14px; border-radius: 16px; background: #fff; color: var(--ink); box-shadow: 0 10px 18px -12px rgba(142, 15, 65, .6); }
        .today header { position: static; padding: 0; background: none; display: flex; gap: 10px; align-items: center; justify-content: space-between; }
        .today small { display: block; font-size: .8rem; color: var(--ink-3); }
        .today ol { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: 6px; margin: 10px 0 0; padding: 0; list-style: none; }
        .today li { padding: 7px 2px; border-radius: 12px; background: var(--ground); text-align: center; }
        .today li b { display: block; font-size: 1.05rem; font-weight: 600; font-variant-numeric: tabular-nums; }
        .today li.none b { color: var(--ink-3); font-weight: 400; }
        .today li.miss { background: var(--warn-pale); }
        .today li.miss b, .today li.miss small { color: var(--warn); }
        .today p { display: flex; gap: 8px; align-items: center; justify-content: space-between; margin: 10px 0 0; font-size: .84rem; color: var(--ink-2); }
        .today p a { flex: none; padding: 12px 0; font-weight: 600; white-space: nowrap; }
        main > h2 { margin: 10px 0 -4px; font-size: .95rem; color: var(--ink-2); }
        .apps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px 8px; }
        .apps a { position: relative; display: flex; flex-direction: column; align-items: center; gap: 7px; color: var(--ink); font-size: .8rem; font-weight: 500; line-height: 1.25; text-align: center; text-decoration: none; }
        .apps i { display: grid; place-items: center; width: 60px; height: 60px; border: 1px solid var(--line); border-radius: 20px; background: #fff; color: var(--hr); box-shadow: 0 6px 12px -8px rgba(142, 15, 65, .35); transition: transform .18s cubic-bezier(.16, 1, .3, 1), background .18s; }
        .apps .ic { width: 27px; height: 27px; }
        .apps a:active i { transform: scale(.94); background: var(--hr-pale); }
        .apps em { position: absolute; top: -5px; left: calc(50% + 14px); min-width: 22px; padding: 0 6px; border: 2px solid var(--ground); border-radius: 999px; background: var(--hr); color: #fff; font-size: .75rem; font-style: normal; font-weight: 600; }
        .apps .off, .apps .off i { color: var(--ink-3); }
        .apps .off i { border-style: dashed; background: none; box-shadow: none; }
        .apps small { display: block; font-size: .7rem; font-weight: 400; }
    </style>
@endpush
@section('content')
    @php
        $statuses = \App\Models\AttendanceDay::STATUSES;
        $pointLabels = ['in' => 'เข้า', 'lunch_out' => 'ออกพัก', 'lunch_in' => 'กลับเข้า', 'out' => 'ออก'];
        $tone = ['late' => 'warn', 'incomplete' => 'warn', 'absent' => 'bad', 'present' => 'ok'];
        $badges = ['liff.approve' => $awaiting, 'liff.hr' => $hrAwaiting, 'liff.news' => $unreadNews];
        $latestState = $latestNews?->requires_ack && ! $latestRead?->acknowledged_at ? 'รอรับทราบ' : ($latestNews && ! $latestRead ? 'ใหม่' : null);
        // [จำนวน, ปลายทาง, ไอคอน, ข้อความ, หน่วย] — แถวสุดท้ายเป็นเรื่องที่รอคนอื่น ไม่ใช่รอเรา จึงใช้สีกลาง
        $follow = array_filter([
            [$awaiting, 'liff.approve', 'approve', 'รายการรอคุณอนุมัติ', 'รายการ'],
            [$hrAwaiting, 'liff.hr', 'approve', 'รายการรอฝ่ายบุคคลอนุมัติ', 'รายการ'],
            [$guarantee, 'liff.welfare', 'welfare', 'มีเพื่อนร่วมงานขอให้คุณค้ำประกันเงินกู้', 'รายการ'],
            [$consent, 'liff.time', 'time', 'OT ที่สั่งให้คุณทำ รอคุณยินยอม', 'รายการ'],
            [$incompleteDays, 'liff.adjust', 'alert', 'ขาดงานหรือสแกนไม่ครบ ยังยื่นใบบันทึกเวลาได้', 'วัน'],
            [$needAttachment, 'liff.leave', 'leave', 'ใบลาที่รอแนบหลักฐาน', 'ใบ'],
            // เรื่องเดียวและเป็นประกาศล่าสุด = การ์ด "ประกาศล่าสุด" ด้านล่างบอกแล้ว ไม่ขึ้นซ้ำ
            [$unreadNews > 1 || ! $latestState ? $unreadNews : 0, 'liff.news', 'news', 'ประกาศที่ต้องอ่าน', 'เรื่อง'],
            [$pending, 'liff.history', 'me', 'คำขอของคุณที่รออนุมัติ', 'รายการ'],
        ], fn (array $row) => $row[0]);
        // อักษรย่อบนบัตร: พยัญชนะตัวแรกของชื่อ (ข้ามสระหน้า เช่น เ แ โ)
        preg_match('/[ก-ฮA-Za-z]/u', $employee->first_name ?? '', $initial);
    @endphp
    <section class="idcard" aria-label="บัตรพนักงาน">
        <div class="who">
            <span aria-hidden="true">{{ $initial[0] ?? '' }}</span>
            <div>
                <h1>{{ $employee->full_name }}</h1>
                <p>รหัส {{ $employee->employee_code }}@if ($employee->position) · {{ $employee->position->name }}@endif @if ($employee->department)<br>{{ $employee->department->name }}@endif</p>
            </div>
        </div>
        <div class="today">
            <header>
                <small>วันนี้ {{ now()->locale('th')->isoFormat('dddd D MMM') }}@if ($shiftToday) · {{ $shiftToday }}@endif</small>
                @if ($today)<span class="pill {{ $tone[$today->status] ?? '' }}">{{ $statuses[$today->status] ?? $today->status }}@if ($today->late_minutes) {{ $today->late_minutes }} นาที@endif</span>@endif
            </header>
            <ol aria-label="เวลาวันนี้">
                @foreach ($points as $point => $time)
                    @php $miss = $point === 'lunch_in' && $lunchMissing; @endphp
                    <li @class(['none' => ! $time && ! $miss, 'miss' => $miss])><small>{{ $pointLabels[$point] }}</small><b>{{ $time ?? ($miss ? 'ขาด' : '–') }}</b></li>
                @endforeach
            </ol>
            @foreach ($otToday as $ot)
                <p><span>OT {{ substr($ot->start_time, 0, 5) }}–{{ substr($ot->end_time, 0, 5) }}</span><span class="pill {{ $ot->status === 'approved' ? 'ok' : 'warn' }}">{{ ['approved' => 'อนุมัติแล้ว', 'pending' => 'รออนุมัติ', 'consent' => 'รอคุณยินยอม'][$ot->status] }}</span></p>
            @endforeach
            @if ($lunchMissing)
                <p><span>ยังไม่มีเวลากลับเข้างานช่วงบ่าย</span><a href="{{ route('liff.adjust', ['work_date' => now()->toDateString()]) }}">ยื่นใบบันทึกเวลา</a></p>
            @endif
        </div>
    </section>

    @if ($follow)
        <h2>ต้องติดตาม</h2>
        <section class="list">
            @foreach ($follow as [$number, $route, $icon, $text, $unit])
                <a href="{{ route($route) }}"><i @class(['chip', 'hr' => $route === 'liff.history'])><svg class="ic" aria-hidden="true"><use href="#i-{{ $icon }}"/></svg></i><span>{{ $text }}</span><b class="count">{{ $number }} {{ $unit }}</b><svg class="ic" aria-hidden="true"><use href="#i-go"/></svg></a>
            @endforeach
        </section>
    @endif

    <h2>เมนู</h2>
    <nav class="apps" aria-label="เมนู">
        @foreach ($menu as $item)
            <a href="{{ isset($item['route']) ? route($item['route']) : route('liff.soon', $item['soon']) }}" @class(['off' => isset($item['soon'])])>
                <i><svg class="ic" aria-hidden="true"><use href="#i-{{ $item['icon'] }}"/></svg></i>
                <span>{{ $item['label'] }}@isset($item['soon'])<small>ยังไม่เปิดใช้</small>@endisset</span>
                @if ($badges[$item['route'] ?? ''] ?? 0)<em>{{ $badges[$item['route']] }}</em>@endif
            </a>
        @endforeach
    </nav>

    @if ($latestNews)
        <h2>ประกาศล่าสุด</h2>
        <section class="list">
            <a href="{{ route('liff.news.show', $latestNews->id) }}">
                <i class="chip hr"><svg class="ic" aria-hidden="true"><use href="#i-news"/></svg></i>
                <div>
                    <b>{{ $latestNews->title }}</b>
                    <small>{{ $thai($latestNews->published_at, 'D MMM') }} {{ $latestNews->published_at->year + 543 }}@if ($latestState)<b class="count">{{ $latestState }}</b>@endif</small>
                </div>
                <svg class="ic" aria-hidden="true"><use href="#i-go"/></svg>
            </a>
        </section>
    @endif

    @if (config('hr.contact_url'))
        <p class="muted" style="text-align:center"><a href="{{ config('hr.contact_url') }}">ติดต่อฝ่ายบุคคล</a></p>
    @endif
@endsection
