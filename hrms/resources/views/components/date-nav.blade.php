{{--
    ตัวเลือกวันที่แบบเดียวกันทุกหน้า: ‹ [ช่วงที่เลือก ▾] › + ปุ่มกลับปัจจุบัน — ตรรกะอยู่ใน resources/js/pb-date.js
    mode  day | month | year | range
    bind  นิพจน์ Alpine ที่ผูกกับ Livewire (ค่าเริ่มต้นมาจาก model)
    value ค่าปัจจุบัน (ใช้วาดข้อความครั้งแรก), current ค่าของ "ปัจจุบัน", note ข้อความเล็กต่อท้าย, prefix คำนำหน้า
--}}
@props(['mode' => 'month', 'model' => null, 'bind' => null, 'value' => null, 'current' => null, 'max' => null, 'note' => null, 'prefix' => null, 'label' => null, 'clearable' => false, 'large' => false])
@php
    $today = now();
    $current ??= match ($mode) { 'day' => $today->toDateString(), 'month' => $today->format('Y-m'), 'year' => $today->format('Y'), default => null };
    $bind ??= "\$wire.\$entangle('{$model}', true)";
    $cutoff = (int) \App\Support\HrRules::value('cutoff_day');
    $config = \Illuminate\Support\Js::from([
        'mode' => $mode, 'today' => $today->toDateString(), 'max' => $max, 'current' => $current,
        'cutoff' => $cutoff >= 1 && $cutoff <= 27 ? $cutoff : null,
    ]);
    $currentLabel = ['day' => 'วันนี้', 'month' => $prefix ? "{$prefix}นี้" : 'เดือนนี้', 'year' => 'ปีนี้'][$mode] ?? null;
    $unit = ['day' => 'วัน', 'month' => $prefix ?? 'เดือน', 'year' => 'ปี', 'range' => 'ช่วง'][$mode];
    $label ??= ['day' => 'เลือกวันที่', 'month' => 'เลือกเดือน', 'year' => 'เลือกปี', 'range' => 'เลือกช่วงวันที่'][$mode];
@endphp
<div x-data="pbDate({ ...{{ $config }}, value: {{ $bind }} })" {{ $attributes->class(['pb-date', 'is-large' => $large]) }}>
    <button type="button" class="pb-date-step" x-on:click="step(-1)" x-bind:disabled="! stepped(-1)" aria-label="{{ $unit }}ก่อน" title="{{ $unit }}ก่อน">@svg('heroicon-m-chevron-left')</button>

    <button type="button" class="pb-date-main" x-ref="button" x-on:click="toggle()" x-bind:aria-expanded="open" aria-haspopup="dialog" aria-label="{{ $label }}">
        @svg('heroicon-o-calendar-days')
        <span>@if ($prefix){{ $prefix }} @endif<b x-text="text">{{ \App\Support\ThaiDate::label($mode, $value) }}</b>@if ($note)<small>{{ $note }}</small>@endif</span>
        @svg('heroicon-m-chevron-down')
    </button>

    <button type="button" class="pb-date-step" x-on:click="step(1)" x-bind:disabled="! stepped(1)" aria-label="{{ $unit }}ถัดไป" title="{{ $unit }}ถัดไป">@svg('heroicon-m-chevron-right')</button>

    @if ($currentLabel)
        <button type="button" class="pb-date-now" x-on:click="goCurrent()" x-show="! isCurrent" @if ((string) $value === (string) $current) style="display:none" @endif>{{ $currentLabel }}</button>
    @endif

    {{-- wire:ignore: ตารางในแผงวาดด้วย Alpine ล้วน ไม่ให้ Livewire morph ทับตอนเปิดอยู่ --}}
    <div class="pb-date-pop is-{{ $mode }}" x-ref="pop" popover wire:ignore role="dialog" aria-label="{{ $label }}"
         x-on:toggle="open = $event.newState === 'open'" x-on:resize.window="close()" x-on:scroll.window="if (open && innerWidth > 640) place()" x-on:keydown="move($event)">
        <template x-if="mode === 'range'">
            <div class="pb-date-presets">
                <template x-for="p in presets" x-bind:key="p.label">
                    <button type="button" x-text="p.label" x-on:click="set(p.value)" x-bind:class="{ 'is-selected': p.on }"></button>
                </template>
            </div>
        </template>

        <div class="pb-date-body">
            <div class="pb-date-head">
                <button type="button" x-on:click="page(-1)" aria-label="ก่อนหน้า">@svg('heroicon-m-chevron-left')</button>
                <button type="button" class="is-title" x-on:click="zoomOut()" x-bind:disabled="panel === 'year'"><span x-text="title"></span></button>
                <button type="button" x-on:click="page(1)" aria-label="ถัดไป">@svg('heroicon-m-chevron-right')</button>
            </div>
            <template x-if="panel === 'day'">
                <div class="pb-date-dow" aria-hidden="true"><span>จ.</span><span>อ.</span><span>พ.</span><span>พฤ.</span><span>ศ.</span><span>ส.</span><span>อา.</span></div>
            </template>
            <div class="pb-date-grid" x-bind:class="'is-' + panel">
                <template x-for="c in cells" x-bind:key="c.v">
                    <button type="button" data-cell x-text="c.label" x-on:click="pick(c.v)" x-bind:disabled="c.disabled" x-bind:aria-label="c.aria" x-bind:aria-pressed="c.classes['is-selected'] ? 'true' : 'false'" x-bind:class="c.classes"></button>
                </template>
            </div>
            <p class="pb-date-hint" x-show="mode === 'range'" x-text="picking ? 'กดวันสุดท้ายของช่วง' : 'กดวันแรก แล้วกดวันสุดท้าย'"></p>
            <div class="pb-date-foot">
                @if ($currentLabel)<button type="button" x-on:click="goCurrent()">{{ $currentLabel }}</button>@endif
                @if ($clearable)<button type="button" x-on:click="clear()">{{ $mode === 'range' ? 'ทุกวัน' : 'ทั้งหมด' }}</button>@endif
                <button type="button" x-on:click="close()">ปิด</button>
            </div>
        </div>
    </div>
</div>
