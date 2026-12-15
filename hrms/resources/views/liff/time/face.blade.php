@extends('liff.layout')
@section('title', 'บันทึกใบหน้า')
@section('back', route('liff.checkin'))
@section('backLabel', 'ลงเวลาสำรอง')
@section('content')
    @if ($enrolled)
        <section>
            <div class="note ok" style="margin:0 0 12px">บันทึกใบหน้าแล้วเมื่อ {{ \App\Support\ThaiDate::day($enrolled->created_at->toImmutable()) }}</div>
            <p class="muted" style="margin:0">ต้องการบันทึกใหม่ หรือถอนความยินยอมให้ลบข้อมูลใบหน้า กรุณาติดต่อฝ่ายบุคคล</p>
        </section>
    @else
        <form method="post" action="{{ route('liff.face') }}" enctype="multipart/form-data">
            @csrf
            {{-- ขั้น 1 ขอความยินยอม → ขั้น 2 ถ่ายภาพ (กล้องเปิดหลังกดยินยอมเท่านั้น) --}}
            <section id="face-consent">
                <p>ระบบจะถ่ายภาพใบหน้าของคุณ 1 ครั้ง แล้วเก็บข้อมูลใบหน้าไว้ เพื่อใช้ยืนยันว่าเป็นคุณทุกครั้งที่ลงเวลาสำรอง</p>
                <div class="row"><span>ใช้ทำอะไร</span><b>ยืนยันตัวตอนลงเวลาสำรองเท่านั้น</b></div>
                <div class="row"><span>เก็บที่ไหน</span><b>เครื่องของบริษัท</b></div>
                <div class="row"><span>ลบเมื่อไร</span><b>เมื่อถอนความยินยอมหรือพ้นสภาพ</b></div>
                <fieldset style="margin-top:14px">
                    <legend>ข้อมูลชีวภาพ (PDPA)</legend>
                    <label class="pick"><input type="checkbox" name="consent" value="1" required><span>ข้าพเจ้ายินยอมให้บริษัทเก็บและใช้ข้อมูลใบหน้าเพื่อยืนยันตัวตนในการลงเวลา</span></label>
                </fieldset>
                <button type="button" id="face-next">ถัดไป</button>
                <p class="muted" style="margin:10px 0 0">ไม่ยินยอมก็ได้ ใช้เครื่องสแกนหรือยื่นใบบันทึกเวลาแทน</p>
            </section>
            <div id="face-capture" hidden>
                <section>
                    <template id="face-camera">@include('liff.partials.camera', ['hint' => 'วางใบหน้าให้อยู่ในกรอบ มองตรงที่กล้อง'])</template>
                    <button class="ok">บันทึกใบหน้า</button>
                </section>
                <section>
                    <h2>ให้สแกนผ่านง่าย</h2>
                    <div class="row"><span>ถอดหน้ากาก แว่นกันแดด และหมวก</span></div>
                    <div class="row"><span>อยู่ในที่สว่าง ไม่ย้อนแสง</span></div>
                    <div class="row"><span>ถือโทรศัพท์ระดับสายตา</span></div>
                </section>
            </div>
        </form>
        <script>
            document.getElementById('face-next').addEventListener('click', () => {
                const consent = document.querySelector('[name=consent]');
                if (! consent.checked) { consent.reportValidity(); return; }
                document.getElementById('face-consent').hidden = true;
                const capture = document.getElementById('face-capture'), camera = document.getElementById('face-camera');
                capture.hidden = false;
                // ใส่กรอบกล้องตอนนี้ สคริปต์ของกรอบจึงเพิ่งขอสิทธิ์กล้องหลังยินยอม (สคริปต์ใน template ไม่รันเอง ต้องสร้างใหม่)
                const holder = camera.parentNode;
                holder.insertBefore(camera.content, camera);
                holder.querySelectorAll('script').forEach((old) => { const fresh = document.createElement('script'); fresh.textContent = old.textContent; old.replaceWith(fresh); });
            });
        </script>
    @endif
@endsection
