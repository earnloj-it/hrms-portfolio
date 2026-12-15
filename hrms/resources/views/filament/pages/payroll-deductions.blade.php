<x-filament-panels::page>
    @php
        $rows = $this->rows();
        $can = $this->canManage();
        $kinds = \App\Support\Deductions::KINDS;
        $hints = $this->hints();
        $welfare = $this->welfareDefault();
        $issued = $rows->where('issued', true)->count();
        $plain = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $department = false;
    @endphp

    <div class="pb-tt pb-dd" x-data="{ q: '' }">
        <div class="pb-lc-bar">
            <x-date-nav mode="month" model="month" :value="$this->month" large />
            <input type="search" class="pb-dd-search" placeholder="ค้นหาชื่อ / รหัส" x-model.debounce.150ms="q" aria-label="ค้นหาพนักงานในตาราง">
        </div>

        <p class="pb-tt-help">
            <b>ติ๊ก = หักรายการนี้กับคนนี้</b> · ช่อง "ประจำ" ใช้ทุกเดือนจนกว่าจะแก้ · ช่อง "เดือนนี้" เป็นตัวเลขของ {{ \App\Support\ThaiDate::label('month', $this->month) }} เท่านั้น · ขาด-ลา-มาสาย: สายและลาไม่รับค่าจ้างระบบคิดเอง ใส่เฉพาะวันขาดงาน ·
            บันทึกเองทันทีที่ติ๊กหรือออกจากช่อง {!! $can ? '' : '· <b>หน้านี้ดูอย่างเดียว</b> — แก้ไขที่เมนู “รายการหักและเงินกู้”' !!}
        </p>
        @if ($issued)<p class="pb-day-stale"><b>{{ $issued }} คนออกสลิปเดือนนี้แล้ว</b> — ช่อง "เดือนนี้" ของคนเหล่านั้นแก้ไม่ได้จนกว่าจะยกเลิกการออกสลิป</p>@endif

        @if ($rows->isEmpty())
            <div class="pb-panel pb-empty"><span class="pb-empty-mascot" aria-hidden="true"></span><p><b>ไม่มีพนักงานในเดือนนี้</b></p></div>
        @else
            <div class="pb-dd-wrap" wire:key="dd-{{ $this->month }}-{{ $this->version }}" wire:loading.class="is-loading" wire:target="month, tickAll, mountAction, callMountedAction">
                <table class="pb-dd-table">
                    <thead>
                        <tr>
                            <th scope="col">ชื่อ <small>{{ $rows->count() }} คน</small></th>
                            @foreach ($kinds as $key => $kind)
                                <th scope="col">
                                    <span>{{ $kind['label'] }}</span>
                                    <small>{{ $hints[$key] }}</small>
                                    @if ($can)
                                        <span class="pb-dd-all">
                                            <button type="button" wire:click="tickAll('{{ $key }}', true)" wire:confirm="ติ๊ก &quot;{{ $kind['label'] }}&quot; ให้ทุกคนในตารางนี้?">ทุกคน</button>
                                            <button type="button" wire:click="tickAll('{{ $key }}', false)" wire:confirm="เอาติ๊ก &quot;{{ $kind['label'] }}&quot; ออกจากทุกคนในตารางนี้?">ล้าง</button>
                                        </span>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php $e = $row['employee']; $id = $e->id; @endphp
                            @if ($department !== $e->department_id)
                                @php $department = $e->department_id; @endphp
                                <tr class="is-group" x-show="!q"><th colspan="{{ count($kinds) + 1 }}">{{ $e->department?->name ?? 'ไม่ระบุหน่วยงาน' }}</th></tr>
                            @endif
                            <tr wire:key="dd-{{ $id }}" data-k="{{ mb_strtolower($e->employee_code.' '.$e->full_name.' '.$e->nickname) }}" x-show="!q || $el.dataset.k.includes(q.toLowerCase())">
                                <th scope="row">
                                    <a class="pb-tt-name" href="{{ $this->employeeUrl($id) }}">{{ $e->full_name }}</a>
                                    <small>{{ $e->employee_code.($row['issued'] ? ' · ออกสลิปแล้ว' : '') }}</small>
                                </th>
                                @foreach ($kinds as $key => $kind)
                                    @php $st = $row['state'][$key]; $name = $kind['label'].' — '.$e->full_name; @endphp
                                    <td>
                                        <div class="pb-dd-cell">
                                            <input type="checkbox" class="pb-dd-tick" @checked($st['enabled']) @disabled(! $can) aria-label="หัก {{ $name }}"
                                                @change="$wire.tickDeduction({{ $id }}, '{{ $key }}', $event.target.checked)">
                                            @switch($kind['type'])
                                                @case('tax')
                                                    <span class="pb-dd-in" x-data="{ mode: '{{ $st['mode'] }}' }">
                                                        <select x-model="mode" @disabled(! $can) aria-label="แบบภาษี {{ $e->full_name }}" @change="$wire.setDeduction({{ $id }}, 'tax', 'mode', mode)">
                                                            <option value="pnd3">ภงด.3</option>
                                                            <option value="pnd1">ภงด.1</option>
                                                        </select>
                                                        <input type="number" min="0" step="0.01" inputmode="decimal" x-show="mode === 'pnd1'" x-cloak value="{{ $plain($st['amount']) }}" placeholder="บาท" @disabled(! $can)
                                                            aria-label="ยอด ภงด.1 ต่อเดือน {{ $e->full_name }}" @change="$wire.setDeduction({{ $id }}, 'tax', 'amount', $event.target.value)">
                                                    </span>
                                                    @break
                                                @case('monthly')
                                                @case('days')
                                                    <span class="pb-dd-in">
                                                        <input type="number" min="0" step="{{ $kind['type'] === 'days' ? '0.5' : '0.01' }}" inputmode="decimal" value="{{ $plain($row['inputs'][$key] ?? null) }}"
                                                            placeholder="{{ $kind['type'] === 'days' ? 'วัน' : 'บาท' }}" @disabled(! $can || $row['issued']) aria-label="{{ $name }} เดือนนี้"
                                                            @change="$wire.setPayrollInput({{ $id }}, '{{ $key }}', $event.target.value)">
                                                    </span>
                                                    @break
                                                @case('fixed')
                                                @case('flat')
                                                @case('guarantee')
                                                    @php $balance = $row['balances'][$key] ?? null; @endphp
                                                    <span class="pb-dd-in">
                                                        <input type="number" min="0" step="0.01" inputmode="decimal" value="{{ $plain($st['amount']) }}" placeholder="{{ ['guarantee' => '% OT', 'flat' => $welfare][$kind['type']] ?? 'บาท' }}" @disabled(! $can)
                                                            aria-label="{{ $name }} ต่อเดือน" @change="$wire.setDeduction({{ $id }}, '{{ $key }}', 'amount', $event.target.value)">
                                                        @if ($balance && $balance['remaining'] !== null)<small>เหลือ {{ number_format($balance['remaining']) }}</small>@endif
                                                    </span>
                                                    @break
                                            @endswitch
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="pb-tt-help">
            ยอดรวมที่ต้องหัก / ยอดที่หักมาแล้วก่อนเข้าระบบ (กยศ. · คืนเงินยืม · ประกันผลงาน) และหมายเหตุของ "อื่นๆ" ตั้งที่หน้า พนักงาน › เงินเดือน ของแต่ละคน (กดชื่อ) ·
            "คืนเงินยืม" กับ "ประกันผลงาน" ติ๊กแยกกัน แต่บนสลิปพิมพ์รวมเป็นบรรทัด "คืนเงินยืม/ประกัน" ·
            อัตรา % ของประกันสังคม ภงด.3 ประกันผลงาน และยอดเริ่มต้นของกองทุนสงเคราะห์ลูกจ้าง แก้ที่หน้า กฎบริษัท
        </p>
    </div>
</x-filament-panels::page>
