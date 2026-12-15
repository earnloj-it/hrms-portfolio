@php $url = $this->employeeUrl($p['employee_id']); @endphp
@if ($url)<a href="{{ $url }}" title="{{ $p['code'] }} — ดูสถิติการลาและใบเตือน">{{ $p['name'] }}</a>@else{{ $p['name'] }}@endif
