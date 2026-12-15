@extends('liff.layout')
@section('title', 'สถิติรายเดือน')
@section('back', route('liff.me'))
@section('backLabel', 'ข้อมูลของฉัน')
@section('content')
    @include('liff.partials.metabs')
    @php($maxLate = max(1, $rows->max('lateMinutes') ?? 0, (int) \App\Support\HrRules::value('late_grace_minutes')))
    @if ($years->count() > 1)
        <nav class="tabs" aria-label="ปี">
            @foreach ($years as $y)<a href="{{ route('liff.stats', ['year' => $y]) }}" @if ($y == $year) aria-current="page" @endif>{{ $y + 543 }}</a>@endforeach
        </nav>
    @endif
    <section>
        <h2>ปี {{ $year + 543 }}</h2>
        @if ($rows->isEmpty())
            <p class="muted">ยังไม่มีข้อมูลเวลาของปีนี้</p>
        @else
            <div class="scroll">
                <table>
                    <thead><tr><th>เดือน</th><th>วันงาน</th><th>มา</th><th>สาย<br>ครั้ง</th><th>สาย<br>นาที</th><th>ลา<br>วัน</th><th>ขาด<br>วัน</th><th>OT<br>ชม.</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $month => $row)
                            <tr>
                                <td>{{ \Illuminate\Support\Carbon::create($year, $month)->locale('th')->isoFormat('MMM') }}</td>
                                <td>{{ $row['work'] }}</td><td>{{ $row['present'] }}</td><td>{{ $row['lateTimes'] }}</td><td>{{ $row['lateMinutes'] }}</td>
                                <td>{{ $row['leave'] + 0 }}</td><td>{{ $row['absent'] + 0 }}</td><td>{{ round($row['ot'] / 60, 1) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="muted" style="margin-top:8px">นับตามเดือนปฏิทิน · OT คือชั่วโมงที่อนุมัติและมีเวลาสแกนรองรับ</p>
        @endif
    </section>

    @if ($rows->isNotEmpty())
        <section>
            <h2>นาทีสายรายเดือน</h2>
            @foreach ($rows as $month => $row)
                <div class="row">
                    <div>
                        {{ \Illuminate\Support\Carbon::create($year, $month)->locale('th')->isoFormat('MMMM') }}
                        <div class="track" aria-hidden="true"><i style="width:{{ $row['lateMinutes'] / $maxLate * 100 }}%"></i><u style="left:{{ \App\Support\HrRules::value('late_grace_minutes') / $maxLate * 100 }}%"></u></div>
                    </div>
                    <b>{{ $row['lateMinutes'] }} นาที</b>
                </div>
            @endforeach
            <p class="muted" style="margin-top:8px">เส้นตั้ง = อนุโลม {{ \App\Support\HrRules::value('late_grace_minutes') }} นาทีต่อรอบ</p>
        </section>
    @endif
@endsection
