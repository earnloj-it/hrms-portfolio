@php
    use App\Filament\Pages\OrgChart;

    $name = fn ($e) => trim("{$e->first_name} {$e->last_name}");
    $nick = fn ($e) => $e?->nickname ?: $e?->first_name;
    // หน้าละไม่เกิน 10 แถวแนวตั้ง (หน่วยงานใหญ่แตกเป็นหลายแถว แถวละ ≤ 9 คน) แบ่งให้แต่ละหน้าพอ ๆ กัน ตัวหนังสือยังอ่านได้บน A3
    $pages = [];
    foreach ($tops as $top) {
        $widths = $top['departments']->map(fn ($people) => OrgChart::chains($people)->count());
        $target = (int) ceil($widths->sum() / max(1, ceil($widths->sum() / 10)));
        $chunk = [];
        $cols = 0;
        foreach ($top['departments'] as $dept => $people) {
            $c = $widths[$dept];
            if ($chunk && $cols + $c > $target) {
                $pages[] = [$top, $chunk];
                [$chunk, $cols] = [[], 0];
            }
            $chunk[$dept] = $people;
            $cols += $c;
        }
        $chunk && $pages[] = [$top, $chunk];
    }
    $pageCount = count($pages) + 1;
    $date = now()->format('j/n/').(now()->year + 543);
@endphp
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title>ผังองค์กร Acme Construction {{ $date }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@400;600;700&display=swap" rel="stylesheet">
<style>
    @page { size: 420mm 297mm; margin: 0; }
    * { box-sizing: border-box; margin: 0; }
    body { font-family: Anuphan, "Leelawadee UI", sans-serif; color: #0e1820; background: #dfe7eb; font-variant-numeric: tabular-nums; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .bar { position: sticky; top: 0; z-index: 2; display: flex; gap: 12px; align-items: center; justify-content: center; padding: 10px; background: #0b2230; color: #fff; }
    .bar button { font: inherit; font-weight: 600; padding: 7px 18px; border: 0; border-radius: 8px; background: #12a0cf; color: #fff; cursor: pointer; }
    .page { width: 420mm; height: 297mm; margin: 10px auto; padding: 12mm 14mm 9mm; background: #fff; display: flex; flex-direction: column; overflow: hidden; }
    .ph { display: flex; align-items: center; gap: 18px; padding-bottom: 10px; border-bottom: 2px solid #0878a4; }
    .ph img { height: 44px; }
    .ph div { flex: 1; } .ph h1 { font-size: 22px; line-height: 1.3; } .ph p { font-size: 12.5px; color: #60707b; }
    .ph .pg { flex: none; text-align: right; font-size: 12px; color: #60707b; } .ph .pg b { display: block; font-size: 15px; color: #0e1820; }
    .stage { flex: 1; min-height: 0; overflow: hidden; }
    .fit { width: max-content; margin: 0 auto; }
    .pf { display: flex; justify-content: space-between; padding-top: 6px; border-top: 1px solid #d5dee4; font-size: 10.5px; color: #60707b; }
    .tree ul { position: relative; display: flex; justify-content: center; padding: 18px 0 0; list-style: none; }
    .tree > ul { padding-top: 0; }
    .tree li { position: relative; display: flex; flex-direction: column; align-items: center; padding: 18px 6px 0; }
    .tree li::before, .tree li::after { content: ""; position: absolute; top: 0; right: 50%; width: 50%; height: 18px; border-top: 1.6px solid #8aa3b0; }
    .tree li::after { right: auto; left: 50%; border-left: 1.6px solid #8aa3b0; }
    .tree li:first-child::before, .tree li:last-child::after { border: 0 none; }
    .tree li:last-child::before { border-right: 1.6px solid #8aa3b0; border-radius: 0 6px 0 0; }
    .tree li:first-child::after { border-radius: 6px 0 0 0; }
    .tree li:only-child { padding-top: 0; }
    .tree li:only-child::before, .tree li:only-child::after, .tree > ul > li::before, .tree > ul > li::after { display: none; }
    .tree > ul > li { padding-top: 0; }
    .tree ul ul::before { content: ""; position: absolute; top: 0; left: 50%; height: 18px; border-left: 1.6px solid #8aa3b0; }
    .chain { display: flex; flex-direction: column; align-items: center; }
    .chain > .box + .box { position: relative; margin-top: 16px; }
    .chain > .box + .box::before { content: ""; position: absolute; top: -17px; left: 50%; height: 16px; border-left: 1.6px solid #8aa3b0; }
    .box { width: 180px; min-height: 66px; padding: 5px 6px; border-radius: 9px; color: #fff; background: #4d7183; text-align: center; display: flex; flex-direction: column; justify-content: center; }
    .box > div { padding: 1.5px 2px; line-height: 1.32; border-top: 1px solid rgba(255,255,255,.38); }
    .box > div:first-child { border-top: 0; }
    .box.navy { width: 230px; background: #0b2230; } .box.blue { background: #0878a4; } .box.head { background: #2c5466; }
    .n { font-weight: 700; font-size: 12.5px; } .r { font-size: 10.5px; } .c { font-weight: 600; font-size: 11px; }
    .e { font-size: 10.5px; text-decoration: underline; text-underline-offset: 2px; text-decoration-color: rgba(255,255,255,.55); }
    @media print { body { background: #fff; } .bar { display: none; } .page { margin: 0; break-after: page; } .page:last-child { break-after: auto; } }
</style>
</head>
<body>
<div class="bar"><span>ผังองค์กร · A3 แนวนอน {{ $pageCount }} หน้า · เลือก “บันทึกเป็น PDF” ในหน้าต่างพิมพ์</span><button type="button" onclick="window.print()">ดาวน์โหลด PDF</button></div>

@php
    $md = fn ($e, $line) => '<div class="box navy"><div class="n">'.e($name($e)).'</div><div class="r">'.e($e->position?->name ?? 'กรรมการ').'</div><div class="c">'.e($nick($e)).' · '.e($e->employee_code).'</div><div class="e">'.e($line).'</div></div>';
    $head = fn ($title, $sub, $n) => '<header class="ph"><img src="'.asset('images/acme-logo.png').'" alt="Acme Construction"><div><h1>'.e($title).'</h1><p>'.e($sub).'</p></div><div class="pg"><b>หน้า '.$n.'/'.$pageCount.'</b>ข้อมูล ณ '.$date.'</div></header>';
    $foot = '<footer class="pf"><span>ล.1 = ผู้อนุมัติลำดับ 1 · กรรมการกำกับสายงานอนุมัติลำดับ 2 ลากิจ/พักร้อน</span><span>บริษัท แอคมี คอนสตรัคชั่น จำกัด · ACME-HRMS</span></footer>';
@endphp

<section class="page">
    {!! $head('ผังองค์กร บริษัท แอคมี คอนสตรัคชั่น จำกัด', 'ภาพรวมตามสายอนุมัติ', 1) !!}
    <div class="stage"><div class="fit"><div class="tree"><ul><li>
        <div class="box navy"><div class="n">บริษัท แอคมี คอนสตรัคชั่น จำกัด</div><div class="c">พนักงาน {{ $total }} คน</div></div>
        <ul>
            @foreach ($tops as $top)
                <li>{!! $md($top['employee'], 'กำกับ '.$top['count'].' คน') !!}
                    <ul>
                        @foreach ($top['departments']->keys()->chunk(4) as $col)
                            <li><div class="chain">
                                @foreach ($col as $dept)
                                    @php $people = $top['departments'][$dept]; $lead = $people->first(fn ($e) => $reports->has($e->id)); @endphp
                                    <div class="box blue"><div class="n">{{ $dept }}</div><div class="c">{{ $people->count() }} คน</div>@if ($lead)<div class="e">หัวหน้า คุณ{{ $nick($lead) }}</div>@endif</div>
                                @endforeach
                            </div></li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    </li></ul></div></div></div>
    {!! $foot !!}
</section>

@foreach ($pages as $i => [$top, $departments])
    <section class="page">
        {!! $head('สายงานคุณ'.$nick($top['employee']), $name($top['employee']).' · '.implode(', ', array_keys($departments)), $i + 2) !!}
        <div class="stage"><div class="fit"><div class="tree"><ul><li>
            {!! $md($top['employee'], 'กรรมการกำกับสายงาน') !!}
            <ul>
                @foreach ($departments as $dept => $people)
                    <li>
                        <div class="box blue"><div class="n">{{ $dept }}</div><div class="c">{{ $people->count() }} คน</div></div>
                        <ul>
                            @foreach (OrgChart::chains($people) as $chain)
                                <li><div class="chain">
                                    @foreach ($chain as $e)
                                        <div @class(['box', 'head' => $reports->has($e->id)])>
                                            <div class="n">{{ $name($e) }}</div>
                                            <div class="r">{{ $e->position?->name ?? '–' }}</div>
                                            <div class="c">{{ $e->nickname ? $e->nickname.' · ' : '' }}{{ $e->employee_code }}</div>
                                            <div class="e">{{ $e->manager ? 'ผู้อนุมัติ ล.1 คุณ'.$nick($e->manager) : 'ไม่มีผู้อนุมัติ ล.1' }}</div>
                                        </div>
                                    @endforeach
                                </div></li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ul>
        </li></ul></div></div></div>
        {!! $foot !!}
    </section>
@endforeach

<script>
    // ย่อ/ขยายผังให้พอดีหน้า A3 แล้วเปิดหน้าต่างพิมพ์ให้เลย (ใช้ zoom ไม่ใช่ transform — transform ทำให้ Chrome ย่อทั้งหน้าตอนพิมพ์)
    function fit() {
        document.querySelectorAll('.page').forEach(pg => {
            const st = pg.querySelector('.stage'), f = pg.querySelector('.fit');
            f.style.zoom = 1;
            const s = Math.min(1.3, st.clientWidth / f.scrollWidth, (st.clientHeight - 16) / f.scrollHeight);
            f.style.zoom = s;
            f.style.marginTop = Math.max(10, (st.clientHeight - f.scrollHeight * s) * 0.3) + 'px';
        });
    }
    document.fonts.ready.then(() => { fit(); setTimeout(() => window.print(), 300); });
</script>
</body>
</html>
