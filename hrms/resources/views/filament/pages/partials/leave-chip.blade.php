{{-- ชิปชื่อคนลา 1 คนใน 1 วัน — กรอบประตามภาษา "ตารางงาน" (ฟ้า = ได้ค่าจ้าง, กรมท่า = ไม่รับค่าจ้าง, ส้ม = รออนุมัติ); ครึ่งวัน = ระบายครึ่งเดียว --}}
@php
    $detail = $entry['type'].($entry['part'] ? ' · '.$entry['part'] : '');
    $title = trim("{$entry['code']} {$entry['name']}")." · {$detail}".($entry['status'] === 'pending' ? ' · รออนุมัติ' : '');
    $class = 'pb-month-chip is-'.$entry['status'].($entry['paid'] ? '' : ' is-unpaid').match ($entry['part_key']) {
        'am' => ' is-am',
        'pm' => ' is-pm',
        'hour' => ' is-hour',
        default => '',
    };
@endphp
@if ($entry['url'])
    <a href="{{ $entry['url'] }}" class="{{ $class }}" title="{{ $title }} — กดเพื่อดูสถิติการลา">
        <b>{{ $entry['name'] }}</b><small>{{ $detail }}@if ($entry['status'] === 'pending')<em> · รออนุมัติ</em>@endif</small>
    </a>
@else
    <span class="{{ $class }}" title="{{ $title }}">
        <b>{{ $entry['name'] }}</b><small>{{ $detail }}@if ($entry['status'] === 'pending')<em> · รออนุมัติ</em>@endif</small>
    </span>
@endif
