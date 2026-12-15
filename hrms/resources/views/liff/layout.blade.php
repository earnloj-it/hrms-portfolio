<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'HR') · ACME HR</title>
    {{-- แบบ "บัตรพนักงาน" (ผู้ใช้เลือก 5 ธ.ค. 2569 — DESIGN.md): พื้นอมชมพู การ์ดขาวมุมมน ชมพูบานเย็นเป็นสีหลัก ตรงกับแท็บ HR บน rich menu · ฟอนต์ Prompt ตัวเดียวกับ LIFF ของ chatbotFM --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --hr: #c2185b; --hr-deep: #8e0f41; --hr-pale: #fbe3ec; --ok: #14603a; --ok-pale: #e1f2e8; --ink: #1f1d1e; --ink-2: #47423f; --ink-3: #6b6468; --line: #e7e4e3; --ground: #f5f4f3; --soft: #efedec; --warn: #a54a06; --warn-pale: #fdeed9; --bad: #b42318; --bad-pale: #fde7e4; }
        * { box-sizing: border-box; }
        [hidden] { display: none !important; }
        ::selection { background: var(--hr); color: #fff; }
        body { margin: 0; background: var(--ground); color: var(--ink); font-family: 'Prompt', system-ui, sans-serif; font-size: 16px; line-height: 1.5; -webkit-text-size-adjust: 100%; caret-color: var(--hr); accent-color: var(--hr); }
        .ic { flex: none; width: 24px; height: 24px; fill: none; stroke: currentColor; stroke-width: 1.75; stroke-linecap: round; stroke-linejoin: round; }
        header, main { max-width: 34rem; margin: 0 auto; }
        header { padding: 14px 16px 0; }
        .brand { display: flex; justify-content: space-between; align-items: center; min-height: 44px; font-size: .82rem; color: var(--ink-3); }
        .brand b { margin-right: 8px; font-size: .95rem; font-weight: 700; letter-spacing: .04em; color: var(--hr-deep); }
        .back { display: inline-flex; align-items: center; min-height: 44px; padding: 4px 15px 4px 7px; border: 1px solid var(--line); border-radius: 999px; background: #fff; color: var(--hr-deep); font-size: .85rem; font-weight: 500; text-decoration: none; white-space: nowrap; }
        .back .ic { width: 20px; height: 20px; } .back.next { padding: 4px 5px 4px 13px; }
        header h1 { margin: 10px 0 0; font-size: 1.45rem; font-weight: 600; line-height: 1.3; text-wrap: balance; }
        main { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; padding: 14px 16px calc(28px + env(safe-area-inset-bottom)); }
        section { padding: 16px; background: #fff; border: 1px solid var(--line); border-radius: 20px; }
        h2 { margin: 0 0 8px; font-size: 1rem; font-weight: 600; }
        h2 small, .muted { font-size: .82rem; font-weight: 400; color: var(--ink-3); }
        p { margin: 0 0 8px; } p:last-child { margin-bottom: 0; }
        a { color: var(--hr-deep); text-underline-offset: 3px; }
        .row { display: flex; gap: 10px; justify-content: space-between; align-items: baseline; padding: 10px 0; border-top: 1px solid var(--line); font-size: .95rem; }
        h2 + .row, .row:first-child { border-top: 0; padding-top: 0; }
        .row:last-child { padding-bottom: 0; }
        .row b, .row > .muted:last-child { white-space: nowrap; font-variant-numeric: tabular-nums; }
        .row > div { flex: 1; min-width: 0; }
        .track { position: relative; height: 8px; margin: 4px 0 2px; border-radius: 999px; background: var(--hr-pale); overflow: hidden; }
        .track i { display: block; height: 100%; border-radius: 999px; background: var(--hr); }
        .track u { position: absolute; top: 0; bottom: 0; width: 2px; background: var(--ink-2); }
        /* แถวที่มีแถบ: แถบและคำอธิบายขึ้นบรรทัดของตัวเองเต็มความกว้าง ไม่ขึ้นกับความยาวตัวเลขด้านขวา */
        .row:has(.track) { flex-wrap: wrap; row-gap: 0; } .row:has(.track) > div { display: contents; }
        .row:has(.track) > b { order: 1; margin-left: auto; } .row .track { order: 2; flex: 0 0 100%; } .row:has(.track) .muted { order: 3; flex: 0 0 100%; }
        .is-warn { color: var(--warn); } .is-bad { color: var(--bad); } .is-ok { color: var(--ok); }
        .badge { display: inline-block; padding: 2px 11px; border-radius: 999px; font-size: .78rem; font-weight: 500; white-space: nowrap; background: var(--soft); color: var(--ink-2); }
        .badge.pending, .badge.consent { background: var(--warn-pale); color: var(--warn); } .badge.approved { background: var(--ok-pale); color: #14603a; } .badge.rejected { background: var(--bad-pale); color: var(--bad); }
        .pill { display: inline-block; padding: 3px 12px; border-radius: 999px; background: var(--soft); color: var(--ink-2); font-size: .82rem; font-weight: 500; white-space: nowrap; }
        .pill.ok { background: var(--ok-pale); color: #14603a; } .pill.warn { background: var(--warn-pale); color: var(--warn); } .pill.bad { background: var(--bad-pale); color: var(--bad); }
        .list { padding: 0; overflow: hidden; }
        .list > a { display: flex; gap: 12px; align-items: center; padding: 12px 12px 12px 14px; color: var(--ink); font-size: .94rem; text-decoration: none; }
        .list > a + a { border-top: 1px solid var(--line); }
        .list > a:active { background: var(--hr-pale); }
        .list > a > span, .list > a > div { flex: 1; min-width: 0; }
        .list > a > .ic { width: 20px; height: 20px; color: var(--ink-3); }
        .list small { display: block; font-size: .8rem; color: var(--ink-3); }
        .list small .count, .list small .badge { margin-left: 8px; }
        .list > p { padding: 16px; }
        .chip { display: grid; place-items: center; flex: none; width: 38px; height: 38px; border-radius: 13px; background: var(--warn-pale); color: var(--warn); }
        .chip.hr { background: var(--hr-pale); color: var(--hr-deep); }
        .count { padding: 1px 10px; border-radius: 999px; background: var(--warn-pale); color: var(--warn); font-size: .84rem; font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .hr + span + .count { background: var(--soft); color: var(--ink-2); }
        label, legend { display: block; margin: 14px 0 5px; padding: 0; font-size: .9rem; font-weight: 500; }
        label:first-child, legend:first-child { margin-top: 0; }
        .req::after { content: ' *'; color: var(--bad); font-weight: 600; }
        fieldset { min-width: 0; margin: 14px 0 0; padding: 0; border: 0; } fieldset:first-child { margin-top: 0; }
        input:not([type=radio]):not([type=checkbox]), select, textarea { width: 100%; min-width: 0; padding: 12px 14px; border: 1px solid #d9d4d2; border-radius: 12px; background: #fff; color: var(--ink); font: inherit; }
        input:not([type=radio]):not([type=checkbox]):focus, select:focus, textarea:focus { outline: 0; border-color: var(--hr); box-shadow: 0 0 0 3px var(--hr-pale); }
        select { appearance: none; padding-right: 42px; background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%238e0f41' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9.5l6 6 6-6'/%3E%3C/svg%3E") right 12px center / 20px no-repeat; }
        ::placeholder { color: var(--ink-3); }
        input[type=file] { padding: 9px; font-size: .9rem; }
        ::file-selector-button { margin-right: 10px; padding: 5px 13px; border: 1px solid #e3b7c7; border-radius: 999px; background: #fff; color: var(--hr-deep); font: inherit; font-weight: 500; }
        textarea { min-height: 76px; resize: vertical; }
        /* ตัวเลือกที่เรียงต่อกันรวมเป็นรายการเดียว คั่นด้วยเส้น — ไม่ใช่กล่องแยกทีละใบ */
        .pick { display: flex; align-items: flex-start; gap: 10px; margin: -1px 0 0; padding: 12px 14px; border: 1px solid #d9d4d2; font-weight: 400; font-size: .95rem; }
        :not(.pick) + .pick, .pick:first-child { margin-top: 0; border-radius: 14px 14px 0 0; }
        .pick:not(:has(+ .pick)) { margin-bottom: 8px; border-radius: 0 0 14px 14px; }
        :not(.pick) + .pick:not(:has(+ .pick)), .pick:first-child:not(:has(+ .pick)), .two > .pick { margin: 0; border-radius: 14px; }
        .pick:has(input:checked) { position: relative; border-color: var(--hr); background: var(--hr-pale); }
        .pick:has(input:disabled) { background: var(--soft); color: var(--ink-3); }
        .pick input { flex: none; width: 20px; height: 20px; margin: 2px 0 0; }
        .pick span { display: flex; flex: 1; flex-wrap: wrap; justify-content: space-between; gap: 0 12px; } .pick small { color: var(--ink-3); }
        .two { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 10px; margin-top: 14px; } .two:first-child, legend + .two { margin-top: 0; }
        :focus-visible { outline: 2px solid var(--hr); outline-offset: 2px; }
        button, .btn { display: block; width: 100%; margin-top: 16px; padding: 14px; border: 1px solid var(--hr); border-radius: 14px; background: var(--hr); color: #fff; font: inherit; font-weight: 600; text-align: center; text-decoration: none; cursor: pointer; box-shadow: 0 12px 18px -14px rgba(142, 15, 65, .9); transition: transform .18s cubic-bezier(.16, 1, .3, 1); }
        button:active, .btn:active, .tile:active { transform: scale(.98); }
        .btn.ghost, button.ghost { border-color: #e3b7c7; background: #fff; color: var(--hr-deep); box-shadow: none; }
        button.small { display: inline-block; width: auto; margin: 6px 0 0; padding: 6px 14px; border-radius: 999px; font-size: .85rem; font-weight: 500; }
        .attach { display: inline-block; position: relative; margin: 6px 0 0; padding: 6px 14px; border: 1px solid #e3b7c7; border-radius: 999px; color: var(--hr-deep); font-size: .85rem; cursor: pointer; }
        .attach input { position: absolute; inset: 0; width: 100% !important; height: 100%; padding: 0 !important; opacity: 0; cursor: pointer; }
        .attach:focus-within { outline: 2px solid var(--hr); outline-offset: 2px; }
        button.danger { border-color: #e9b4ad; background: #fff; color: var(--bad); box-shadow: none; }
        button.ok { border-color: var(--ok); background: var(--ok); box-shadow: none; }
        .acts { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; } .acts button { margin-top: 10px; }
        .note { padding: 11px 14px; border-radius: 14px; font-size: .92rem; }
        .note.ok { border: 1px solid #a9d6bb; background: var(--ok-pale); color: #14603a; }
        .note.bad, .error { border: 1px solid #e9b4ad; background: var(--bad-pale); color: var(--bad); }
        .note.warn { border: 1px solid #efcf9f; background: var(--warn-pale); color: #7c3a06; }
        .note ul { margin: 0; padding-left: 18px; }
        .error { margin-top: 10px; padding: 11px 14px; border-radius: 14px; font-size: .92rem; }
        .tiles { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .tile { position: relative; display: block; min-height: 88px; padding: 14px 34px 14px 16px; background: #fff; border: 1px solid var(--line); border-radius: 20px; color: var(--ink); text-decoration: none; font-weight: 600; box-shadow: 0 8px 14px -12px rgba(31, 29, 30, .3); transition: transform .18s cubic-bezier(.16, 1, .3, 1); }
        .tile > .ic { display: block; margin-bottom: 8px; color: var(--hr); }
        .tile small { display: block; margin-top: 2px; font-size: .8rem; font-weight: 400; color: var(--ink-3); }
        .tile::after { content: ''; position: absolute; top: 15px; right: 12px; width: 20px; height: 20px; background: var(--hr); -webkit-mask: var(--go) center / contain no-repeat; mask: var(--go) center / contain no-repeat; --go: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M9.5 6l6 6-6 6'/%3E%3C/svg%3E"); }
        .tabs { display: flex; gap: 4px; padding: 4px; overflow-x: auto; background: #fff; border: 1px solid var(--line); border-radius: 999px; } .tabs a { flex: 1; padding: 11px 10px; border-radius: 999px; color: var(--ink-2); font-size: .88rem; text-align: center; text-decoration: none; white-space: nowrap; }
        .tabs a[aria-current] { background: var(--hr); color: #fff; font-weight: 500; }
        .cal { display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; text-align: center; font-size: .85rem; }
        .cal span { color: var(--ink-3); font-size: .75rem; }
        .cal a, .cal i { display: block; padding: 7px 0; border-radius: 10px; background: var(--soft); color: var(--ink-2); font-style: normal; text-decoration: none; font-variant-numeric: tabular-nums; }
        .cal .present { background: var(--ok-pale); color: #14603a; } .cal .late, .cal .incomplete { background: var(--warn-pale); color: #7c3a06; }
        .cal .absent { background: var(--bad-pale); color: var(--bad); } .cal .leave { background: #e2ecfb; color: #1d4f91; } .cal .none { background: none; }
        .cal [aria-current] { outline: 2px solid var(--hr); }
        .legend { display: flex; flex-wrap: wrap; gap: 6px 12px; margin-top: 10px; font-size: .78rem; color: var(--ink-3); }
        .legend i { display: inline-block; width: 10px; height: 10px; margin-right: 4px; border-radius: 3px; }
        .scroll { overflow-x: auto; } table { width: 100%; border-collapse: collapse; font-size: .85rem; font-variant-numeric: tabular-nums; }
        th, td { padding: 7px 6px; border-top: 1px solid var(--line); text-align: right; white-space: nowrap; } th { font-weight: 500; color: var(--ink-3); border-top: 0; } th:first-child, td:first-child { text-align: left; }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; } }
    </style>
    @stack('head')
</head>
<body>
    @php($inside = ! request()->routeIs('liff.entry', 'liff.link', 'liff.idle', 'liff.consent'))
    @include('liff.partials.icons')
    <header>
        <div class="brand">
            <span><b>ACME HR</b>งานบุคคล</span>
            @if ($inside && ! request()->routeIs('liff.home'))<a class="back" href="@yield('back', route('liff.home'))"><svg class="ic" aria-hidden="true"><use href="#i-back"/></svg>@yield('backLabel', 'หน้าแรก')</a>@endif
        </div>
        @unless (request()->routeIs('liff.home'))<h1>@yield('title', 'HR')</h1>@endunless
    </header>
    <main>
        @if (session('ok'))<div class="note ok" role="status">{{ session('ok') }}</div>@endif
        @if ($errors->any())<div class="note bad" role="alert"><ul>@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
        @yield('content')
    </main>
    {{-- ดอกจันแดงที่ป้ายของช่องที่ต้องตอบ — ตามสถานะ required จริงของช่อง (บางช่องเปลี่ยนตามตัวเลือก เช่น ไฟล์แนบของลาป่วย) --}}
    <script>
        (() => {
            const mark = () => document.querySelectorAll('input, select, textarea').forEach((el) => {
                const label = el.labels?.[0];
                if (label && ! label.matches('.pick, .seg label, .attach')) label.classList.toggle('req', el.required);
            });
            addEventListener('change', () => setTimeout(mark));
            mark();
        })();
    </script>
    @if ($inside)
        {{-- ข้อกำหนด 9.6: หน้าจอปิดเองเมื่อไม่ใช้งาน 10 นาที --}}
        <script>
            (() => {
                let timer;
                const arm = () => { clearTimeout(timer); timer = setTimeout(() => location.replace(@json(route('liff.idle'))), {{ \App\Http\Middleware\LiffEmployee::IDLE_SECONDS * 1000 }}); };
                ['pointerdown', 'keydown', 'scroll'].forEach((name) => addEventListener(name, arm, { passive: true }));
                arm();
            })();
        </script>
    @endif
</body>
</html>
