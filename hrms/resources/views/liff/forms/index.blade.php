@extends('liff.layout')
@section('title', $form === 'tax' ? 'ลดหย่อนภาษีปี '.($year + 543) : 'แบบฟอร์มประวัติ')
@section('back', route('liff.me'))
@section('backLabel', 'ข้อมูลของฉัน')
@section('content')
    @php $tone = ['submitted' => 'warn', 'returned' => 'bad', 'verified' => 'ok']; @endphp
    <section>
        @if ($form === 'tax')
            <p class="muted">แจ้งหรือยืนยันข้อมูลลดหย่อนของปีนี้ภายใน 31 ม.ค. ข้อมูลปีก่อนใส่ไว้ให้แล้ว ตรวจแล้วกดยืนยัน · เปลี่ยนแปลงระหว่างปี (สมรส บุตรเกิด ซื้อประกันหรือกองทุนเพิ่ม) แก้ได้ตลอดปี มีผลงวดถัดไป</p>
        @else
            <p class="muted">กรอกทีละหมวดแล้วกดส่ง ฝ่ายบุคคลจะตรวจกับหลักฐานก่อนบันทึกเป็นข้อมูลหลัก · ข้อมูลการจ้าง (รหัส ตำแหน่ง หน่วยงาน วันเริ่มงาน) ฝ่ายบุคคลเป็นผู้แก้</p>
            @if ($confirmed = $rows->max('confirmed_at'))<p class="muted">ยืนยันว่าข้อมูลยังถูกต้องล่าสุด {{ $confirmed->format('d/m/').($confirmed->year + 543) }}</p>@endif
        @endif
        @foreach ($sections as $key => $def)
            @php $row = $rows->get($key); @endphp
            @if (! $def['fields'])
                <div class="row"><span>{{ $def['label'] }} <span class="muted">{{ $def['note'] ?? '' }}</span></span></div>
                @continue
            @endif
            <a class="row" href="{{ route("liff.{$form}.edit", $key) }}">
                <span>{{ $def['label'] }}@if ($row?->status === 'returned' && $row->note)<small class="is-bad"> · {{ $row->note }}</small>@endif</span>
                <span class="pill {{ $tone[$row?->status] ?? '' }}">{{ $row ? \App\Models\EmployeeForm::STATUSES[$row->status] : 'ยังไม่กรอก' }}</span>
            </a>
        @endforeach
    </section>
    @if ($needsConfirm)
        <form method="post" action="{{ route('liff.tax.confirm') }}">
            @csrf
            <section>
                <p class="muted">การยืนยันนี้รวมถึงยืนยันว่าข้อมูลใน<a href="{{ route('liff.profile') }}">แบบฟอร์มประวัติ</a>ยังถูกต้อง</p>
                <p class="muted">กดยืนยันเมื่อตรวจครบทุกหมวดแล้ว ระบบส่งให้ฝ่ายบุคคลตรวจ · ไม่ยืนยันภายในรอบ ระบบคิดภาษีด้วยค่าลดหย่อนส่วนตัวและประกันสังคมเท่านั้น</p>
                <button>ยืนยันข้อมูลลดหย่อนปี {{ $year + 543 }}</button>
            </section>
        </form>
    @endif
@endsection
