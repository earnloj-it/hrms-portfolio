<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>สลิปเงินเดือน {{ $label }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@400;600;700&display=swap" rel="stylesheet">
<style>
    /* A4 แนวตั้ง 2 ใบต่อหน้า — ตัดครึ่งตามเส้นประ */
    @page { size: A4 portrait; margin: 0; }
    * { box-sizing: border-box; margin: 0; }
    body { font-family: Anuphan, "Leelawadee UI", sans-serif; font-size: 10.5pt; line-height: 1.4; color: #0e1820; background: #dfe7eb; font-variant-numeric: tabular-nums; }
    .bar { position: sticky; top: 0; z-index: 2; display: flex; gap: 12px; align-items: center; justify-content: center; padding: 10px; background: #0b2230; color: #fff; }
    .bar button { font: inherit; font-weight: 600; padding: 7px 18px; border: 0; border-radius: 8px; background: #12a0cf; color: #fff; cursor: pointer; }
    .slip { width: 210mm; height: 148.5mm; margin: 8px auto; padding: 9mm 12mm 7mm; background: #fff; display: flex; flex-direction: column; gap: 3mm; overflow: hidden; break-inside: avoid; }
    .slip:nth-of-type(odd) { border-bottom: 1px dashed #9aa8b1; }
    .head { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #0878a4; padding-bottom: 2mm; }
    .head h1 { font-size: 13pt; } .head p { font-size: 9pt; color: #3c4a55; } .head .r { text-align: right; }
    .who { display: grid; grid-template-columns: repeat(4, auto); gap: 0 8mm; font-size: 9.5pt; } .who span { color: #60707b; margin-right: 2mm; }
    .pb-slip-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 6mm; flex: 1; align-items: start; }
    table { width: 100%; border-collapse: collapse; } th { text-align: left; font-weight: 400; }
    thead th { font-weight: 700; font-size: 9pt; color: #3c4a55; border-bottom: 1px solid #9aa8b1; padding: 1mm 0; }
    tbody th, tbody td { padding: 0.9mm 0; vertical-align: top; } tbody small { display: block; font-size: 8pt; color: #60707b; }
    tfoot th, tfoot td { border-top: 1px solid #9aa8b1; font-weight: 700; padding-top: 1.2mm; } .r { text-align: right; white-space: nowrap; }
    .pb-slip-net { display: flex; justify-content: flex-end; align-items: baseline; gap: 4mm; padding: 2mm 3mm; background: #e6f5fb; border-radius: 2mm; } .pb-slip-net b { font-size: 15pt; }
    .foot { display: flex; justify-content: space-between; font-size: 8pt; color: #60707b; }
    .draft { color: #b45309; font-weight: 700; }
    @media print { body { background: #fff; } .bar { display: none; } .slip { margin: 0; } .slip:nth-of-type(even) { break-after: page; } }
</style>
</head>
<body>
<div class="bar"><span>สลิปเงินเดือน {{ $label }} · {{ $rows->count() }} ใบ · A4 แนวตั้ง 2 ใบต่อหน้า</span><button type="button" onclick="window.print()">พิมพ์</button></div>
@forelse ($rows as $row)
    @php $e = $row['employee']; $slip = $row['slip']; @endphp
    <section class="slip">
        <div class="head">
            <div><h1>ใบจ่ายเงินเดือน</h1><p>บริษัท แอคมี คอนสตรัคชั่น จำกัด</p></div>
            <div class="r"><h1>{{ $label }}</h1><p>@if ($slip['status'] === 'issued')ออกเมื่อ {{ $slip['issued_at']?->format('d/m/').($slip['issued_at']?->year + 543) }}@else<span class="draft">ฉบับร่าง — ยังไม่ออกสลิป</span>@endif</p></div>
        </div>
        <div class="who">
            <div><span>รหัส</span>{{ $e->employee_code }}</div>
            <div><span>ชื่อ</span>{{ $e->full_name }}</div>
            <div><span>ตำแหน่ง</span>{{ $e->position?->name ?? '–' }}</div>
            <div><span>หน่วยงาน</span>{{ $e->department?->name ?? '–' }}</div>
        </div>
        @include('payroll.partials.slip-lines', ['slip' => $slip])
        <div class="foot">
            <span>@isset($slip['info']['cycle'])รอบเวลา {{ \Carbon\CarbonImmutable::parse($slip['info']['cycle'][0])->format('d/m') }}–{{ \Carbon\CarbonImmutable::parse($slip['info']['cycle'][1])->format('d/m') }} · @endisset สาย {{ $slip['info']['late_minutes'] ?? 0 }} นาที · OT {{ rtrim(rtrim(number_format((float) ($slip['info']['ot_hours'] ?? 0), 2), '0'), '.') }} ชม.</span>
            <span>เอกสารนี้ออกโดยระบบ ACME-HRMS</span>
        </div>
    </section>
@empty
    <p style="padding:40px;text-align:center">ไม่มีสลิปของเดือนนี้</p>
@endforelse
</body>
</html>
