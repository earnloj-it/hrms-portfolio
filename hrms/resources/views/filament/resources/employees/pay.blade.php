@php
    $id = $employee->id;
    $issued = $slip['status'] === 'issued';
    $monthLabel = \App\Support\ThaiDate::label('month', $page->month);
    $plain = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    // ช่องกรอก 1 ช่องของรายการหัก: $call = คำสั่ง Livewire ที่รับค่าเป็นอาร์กิวเมนต์สุดท้าย
    $field = fn (string $label, string $call, $value, string $placeholder = '', bool $locked = false, string $step = '0.01') => sprintf(
        '<label class="pb-ded-f"><span>%s</span><input type="number" min="0" step="%s" inputmode="decimal" value="%s" placeholder="%s" %s x-on:change="$wire.%s, $event.target.value)"></label>',
        e($label), $step, e($plain($value)), e($placeholder), (! $can || $locked) ? 'disabled' : '', $call,
    );
@endphp
<div class="pb-tt pb-pay">
    <div class="pb-lc-bar">
        <x-date-nav mode="month" model="month" :value="$page->month" large />
        <a class="pb-link-btn" href="{{ $printUrl }}" target="_blank" rel="noopener">พิมพ์สลิปเดือนนี้</a>
    </div>

    @foreach ($slip['warnings'] as $warning)
        <p class="pb-day-stale">{{ $warning }}</p>
    @endforeach

    <div class="pb-pay-cols">
        <section class="pb-panel">
            <h3 class="pb-pay-h">สลิปเงินเดือน <span class="pb-tt-st {{ $issued ? 'is-ok' : 'is-part' }}"><i aria-hidden="true"></i>{{ $issued ? 'ออกแล้ว '.$slip['issued_at']?->format('d/m/').($slip['issued_at']?->year + 543) : 'ฉบับร่าง (คำนวณสด)' }}</span></h3>
            @include('payroll.partials.slip-lines', ['slip' => $slip])

            <h3 class="pb-pay-h" style="margin-top:1.25rem">เวลาที่ใช้ทำเงินเดือนเดือนนี้</h3>
            @php $i = $slip['info']; $cut = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.'); @endphp
            <dl class="pb-pay-info">
                @isset($i['cycle'])<div><dt>รอบเวลา</dt><dd>{{ \Carbon\CarbonImmutable::parse($i['cycle'][0])->format('d/m') }} – {{ \Carbon\CarbonImmutable::parse($i['cycle'][1])->format('d/m') }}</dd></div>@endisset
                <div><dt>สายรวม</dt><dd>{{ $i['late_minutes'] ?? 0 }} นาที (เกินอนุโลม {{ $i['late_excess'] ?? 0 }})</dd></div>
                <div><dt>ลาไม่รับค่าจ้าง</dt><dd>{{ $cut($i['unpaid_leave_days'] ?? 0) }} วัน</dd></div>
                <div><dt>ขาดงาน (HR คีย์)</dt><dd>{{ $cut($i['absent_days'] ?? 0) }} วัน</dd></div>
                <div><dt>OT ที่อนุมัติ</dt><dd>{{ $cut($i['ot_hours'] ?? 0) }} ชม.</dd></div>
                <div><dt>ฐานประกันสังคม</dt><dd>{{ number_format($i['sso_base'] ?? 0) }} บาท · นายจ้างสมทบ {{ number_format($i['sso_employer'] ?? 0) }}</dd></div>
            </dl>
        </section>

        <section class="pb-panel">
            <h3 class="pb-pay-h">รายการหักของคนนี้ <a class="pb-link-btn" href="{{ $matrixUrl }}">ตารางรวมทุกคน</a></h3>
            <p class="pb-tt-help">ติ๊ก = หักรายการนี้ · บันทึกเองทันที · ตัวเลขขวามือคือยอดที่หักในสลิป{{ $monthLabel }}@unless ($can) · <b>คุณมีสิทธิ์ดูอย่างเดียว</b>@endunless</p>
            @if ($issued)<p class="pb-day-stale">ออกสลิป{{ $monthLabel }}แล้ว — การแก้ตรงนี้มีผลกับเดือนที่ยังไม่ออกสลิปเท่านั้น</p>@endif

            <ul class="pb-ded">
                @foreach (\App\Support\Deductions::KINDS as $key => $kind)
                    @php $st = $state[$key]; $balance = $balances[$key] ?? null; @endphp
                    <li class="pb-ded-row {{ $st['enabled'] ? '' : 'is-off' }}" wire:key="ded-{{ $key }}">
                        <label class="pb-ded-tick">
                            <input type="checkbox" @checked($st['enabled']) @disabled(! $can) x-on:change="$wire.tickDeduction({{ $id }}, '{{ $key }}', $event.target.checked)">
                            <b>{{ $kind['label'] }}</b>
                        </label>
                        <span class="pb-ded-amt">{{ $charged[$key] > 0 ? number_format($charged[$key], 2) : '–' }}</span>

                        @if ($st['enabled'])
                            <div class="pb-ded-set">
                                @switch($key)
                                    @case('tax')
                                        <label class="pb-ded-f"><span>แบบ</span>
                                            <select @disabled(! $can) x-on:change="$wire.setDeduction({{ $id }}, 'tax', 'mode', $event.target.value)">
                                                <option value="pnd3" @selected($st['mode'] === 'pnd3')>ภงด.3 · หัก {{ $rates['pnd3'] }} ของรายรับ</option>
                                                <option value="pnd1" @selected($st['mode'] === 'pnd1')>ภงด.1 · ใส่ยอดต่อเดือน</option>
                                            </select>
                                        </label>
                                        @if ($st['mode'] === 'pnd1'){!! $field('ภาษีต่อเดือน (บาท)', "setDeduction({$id}, 'tax', 'amount'", $st['amount']) !!}@endif
                                        @break
                                    @case('sso')
                                        <p>{{ $rates['sso'] }} ของค่าจ้าง (ไม่รวม OT) · ฐาน {{ $rates['sso_min'] }}–{{ $rates['sso_max'] }} บาท · ระบบคิดเอง</p>
                                        @break
                                    @case('welfare')
                                        {!! $field('หักต่อเดือน (บาท)', "setDeduction({$id}, 'welfare', 'amount'", $st['amount'], $rates['welfare_on'] ? "ว่าง = {$rates['welfare']}" : 'ว่าง = ยังไม่หัก') !!}
                                        <p>{{ $rates['welfare_on'] ? 'ยอดเริ่มต้นของบริษัท '.$rates['welfare'].' บาทต่อเดือน — ใส่ยอดของคนนี้ได้ถ้าต่างจากคนอื่น' : 'ยอดเริ่มต้นของบริษัทตั้งไว้ 0 — หักเฉพาะคนที่ใส่ยอด (ตั้งที่หน้า กฎบริษัท)' }}</p>
                                        @break
                                    @case('electric')
                                    @case('material')
                                        {!! $field("ยอด{$monthLabel} (บาท)", "setPayrollInput({$id}, '{$key}'", $inputs[$key] ?? null, '', $issued) !!}
                                        @break
                                    @case('other')
                                        {!! $field("ยอด{$monthLabel} (บาท)", "setPayrollInput({$id}, 'other'", $inputs['other'] ?? null, '', $issued) !!}
                                        <label class="pb-ded-f is-wide"><span>หักค่าอะไร (แสดงบนสลิป)</span>
                                            <input type="text" maxlength="255" value="{{ $st['note'] }}" @disabled(! $can) x-on:change="$wire.setDeduction({{ $id }}, 'other', 'note', $event.target.value)">
                                        </label>
                                        @break
                                    @case('absence')
                                        {!! $field("วันขาดงาน{$monthLabel}", "setPayrollInput({$id}, 'absence'", $inputs['absence'] ?? null, 'วัน', $issued, '0.5') !!}
                                        <p>มาสายเกินอนุโลมและลาไม่รับค่าจ้าง ระบบคิดเองตามรอบตัดยอด · วันขาดงานคูณค่าจ้างต่อวัน</p>
                                        @break
                                    @case('slf')
                                    @case('loan')
                                        {!! $field('หักต่อเดือน (บาท)', "setDeduction({$id}, '{$key}', 'amount'", $st['amount']) !!}
                                        {!! $field('ยอดรวมที่ต้องหัก', "setDeduction({$id}, '{$key}', 'principal'", $st['principal'], 'ว่าง = หักไปเรื่อย ๆ') !!}
                                        {!! $field('หักมาแล้วก่อนเข้าระบบ', "setDeduction({$id}, '{$key}', 'opening_paid'", $st['opening_paid'] ?: null, '0') !!}
                                        @if ($balance)<p>หักแล้ว <b>{{ number_format($balance['paid'], 2) }}</b>@if ($balance['remaining'] !== null) · คงเหลือ <b>{{ number_format($balance['remaining'], 2) }}</b>@endif</p>@endif
                                        @break
                                    @case('guarantee')
                                        {!! $field('หักต่อเดือน (บาท)', "setDeduction({$id}, 'guarantee', 'amount'", $st['amount'], "ว่าง = {$rates['guarantee']} ของ OT") !!}
                                        {!! $field('เป้าสะสม', "setDeduction({$id}, 'guarantee', 'principal'", $st['principal'], 'ว่าง = ไม่มีเป้า') !!}
                                        {!! $field('สะสมมาแล้วก่อนเข้าระบบ', "setDeduction({$id}, 'guarantee', 'opening_paid'", $st['opening_paid'] ?: null, '0') !!}
                                        @if ($balance)<p>สะสมแล้ว <b>{{ number_format($balance['paid'], 2) }}</b>@if ($balance['remaining'] !== null) · ถึงเป้าอีก <b>{{ number_format($balance['remaining'], 2) }}</b>@endif</p>@endif
                                        @break
                                @endswitch
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="pb-tt-help">ยอดที่หัก/สะสมแล้วนับจากสลิปที่ "ออกแล้ว" เท่านั้น · "คืนเงินยืม" กับ "ประกันผลงาน" พิมพ์รวมเป็นบรรทัด "คืนเงินยืม/ประกัน" บนสลิป</p>
        </section>
    </div>
</div>
