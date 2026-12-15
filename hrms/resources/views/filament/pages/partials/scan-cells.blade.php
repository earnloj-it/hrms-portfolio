{{-- ช่องเวลา 1 วันของ 1 คน (ตารางเวลา รายวัน/รายคน) — $d จาก ScanSheet --}}
@php
    $miss = '<span class="pb-tt-miss">ไม่มี</span>';
    $hm = \App\Support\TimeBar::hhmm(...);
    $hasLunch = $d['lunch_out'] || $d['lunch_in'];
    $scans = $d['scans'] ? 'สแกน '.count($d['scans']).' ครั้ง: '.implode(', ', $d['scans']) : '';
@endphp
<td class="c {{ $d['late'] ? 'is-late' : ($d['in'] || $d['in_missing'] ? '' : 'is-nil') }}" data-label="เข้า" title="{{ $scans }}">@if ($d['in']){{ $d['in'] }}@elseif ($d['in_missing']){!! $miss !!}@else–@endif</td>
<td class="c {{ $hasLunch ? '' : 'is-nil' }}" data-label="พักเที่ยง" title="{{ $scans }}">@if ($d['lunch_missing'] && ! $d['lunch_out'] && ! $d['lunch_in'])<span class="is-nil">ไม่สแกนพัก</span>@elseif ($hasLunch)@if ($d['lunch_out']){{ $d['lunch_out'] }}@else{!! $miss !!}@endif – @if ($d['lunch_in']){{ $d['lunch_in'] }}@else{!! $d['lunch_missing'] ? $miss : '' !!}@endif @else–@endif</td>
<td class="c {{ $d['out'] || $d['out_missing'] ? '' : 'is-nil' }}" data-label="ออก" title="{{ $scans }}">@if ($d['out']){{ $d['out'] }}@elseif ($d['out_missing']){!! $miss !!}@else–@endif</td>
<td class="r {{ $d['late'] ? 'is-late' : 'is-nil' }}" data-label="สาย">{{ $d['late'] ? $d['late'].' นาที' : '–' }}</td>
<td class="r {{ $d['ot'] ? 'is-ot' : 'is-nil' }}" data-label="OT ตามสแกน">@if ($d['ot']){{ $hm($d['ot']) }}<small>ถึง {{ $d['ot_until'] }}</small>@else–@endif</td>
<td class="{{ $d['ot_state'] ? 'is-otreq is-'.$d['ot_state'] : 'is-nil' }}" data-label="ใบขอ OT">{{ match ($d['ot_state']) { 'approved' => 'อนุมัติ '.$hm($d['ot_approved']), 'pending' => 'รออนุมัติ', 'missing' => 'ไม่มีใบขอ', default => '–' } }}</td>
<td data-label="สถานะ"><span class="pb-tt-st is-{{ $d['status'] }}"><i aria-hidden="true"></i>{{ $d['text'] }}</span></td>
