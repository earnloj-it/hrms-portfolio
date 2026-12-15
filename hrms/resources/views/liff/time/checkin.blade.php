@extends('liff.layout')
@section('title', 'ลงเวลาสำรอง')
@section('back', route('liff.time'))
@section('backLabel', 'แจ้งเวลา')
@section('content')
    <section>
        <h2>พิกัดลงเวลา</h2>
        @if ($locations->isEmpty())
            <div class="note warn">ยังไม่มีจุดลงเวลาที่คุณมีสิทธิ์ กรุณาติดต่อฝ่ายบุคคล</div>
        @else
            <p id="gps" class="muted" role="status">กำลังระบุพิกัด…</p>
            <div id="place" hidden>
                <div class="row"><span>จุดลงเวลา</span><b id="place-name"></b></div>
                <div class="row"><span>ระยะห่างจากจุด</span><b id="place-distance"></b></div>
                <p class="muted" id="place-accuracy" style="margin:10px 0 0"></p>
            </div>
        @endif
    </section>

    @if ($locations->isNotEmpty())
        @if ($face && ! $enrolled)
            <section>
                <h2>สแกนใบหน้า</h2>
                <div class="note warn" style="margin:0 0 12px">ยังไม่ได้บันทึกใบหน้า ต้องบันทึกก่อนจึงจะลงเวลาสำรองได้</div>
                <a class="btn" style="margin-top:0" href="{{ route('liff.face') }}">บันทึกใบหน้า</a>
                <p class="muted" style="margin:10px 0 0">ทำครั้งเดียว ใช้เวลาไม่ถึง 1 นาที</p>
            </section>
        @else
            <form method="post" action="{{ route('liff.checkin') }}" enctype="multipart/form-data" id="checkin">
                @csrf
                <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy">
                <section>
                    {{-- กล้องสดในวงรีทุกแบบ: สแกนใบหน้าจริง = เทียบแล้วทิ้งภาพ · โหมดทดลอง/ยังไม่เปิด = เก็บภาพไว้เป็นหลักฐาน --}}
                    <h2>{{ $face ? 'สแกนใบหน้า' : 'ภาพถ่ายหน้างาน' }}</h2>
                    @include('liff.partials.camera', ['hint' => 'วางใบหน้าในกรอบ แล้วกดปุ่มเพื่อลงเวลา', 'required' => $face || $requireSelfie])
                    <div class="acts">
                        <button class="ok" name="direction" value="in" disabled>เข้างาน</button>
                        <button name="direction" value="out" disabled>ออกงาน</button>
                    </div>
                    @if ($face)<a class="btn ghost" href="{{ route('liff.adjust') }}">ยื่นใบบันทึกเวลาแทน</a>@endif
                </section>
            </form>
        @endif
        <script>
            (() => {
                const form = document.getElementById('checkin'), status = document.getElementById('gps');
                const places = @json($places, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
                // ระยะทางที่แสดงเป็นแค่ข้อมูลให้พนักงานดู — เซิร์ฟเวอร์คำนวณและตัดสินเองอีกครั้งตอนกดลงเวลา
                const metres = (a, b) => { const r = Math.PI / 180, x = (b.lng - a.lng) * r * Math.cos((a.lat + b.lat) * r / 2), y = (b.lat - a.lat) * r; return Math.round(Math.sqrt(x * x + y * y) * 6371000); };
                if (! navigator.geolocation) { status.textContent = 'เครื่องนี้อ่านตำแหน่งไม่ได้'; return; }
                navigator.geolocation.watchPosition((position) => {
                    const here = { lat: position.coords.latitude, lng: position.coords.longitude };
                    const near = places.map((place) => ({ ...place, distance: metres(here, place) })).sort((a, b) => a.distance - b.distance)[0];
                    status.hidden = true; document.getElementById('place').hidden = false;
                    document.getElementById('place-name').textContent = near.name;
                    document.getElementById('place-distance').textContent = near.distance + ' ม. (รัศมี ' + near.radius + ' ม.)';
                    document.getElementById('place-accuracy').textContent = 'ความแม่นยำ GPS ±' + Math.round(position.coords.accuracy) + ' เมตร';
                    if (! form) return;
                    form.latitude.value = here.lat; form.longitude.value = here.lng; form.accuracy.value = position.coords.accuracy;
                    form.querySelectorAll('button').forEach((button) => button.disabled = false);
                }, () => { status.className = 'note bad'; status.textContent = 'อ่านตำแหน่งไม่ได้ กรุณาเปิด GPS และอนุญาตให้ LINE ใช้ตำแหน่ง แล้วเปิดหน้านี้ใหม่'; }, { enableHighAccuracy: true, timeout: 20000 });
            })();
        </script>
    @endif

    <section>
        <h2>เวลาของวันนี้</h2>
        @forelse ($punches as $punch)
            <div class="row"><span>{{ $punch->source === 'gps' ? 'ลงเวลาสำรอง' : ($punch->source === 'manual' ? 'ใบบันทึกเวลา' : 'เครื่องสแกน') }}</span><b>{{ $punch->punched_at->format('H:i') }}</b></div>
        @empty
            <p class="muted">ยังไม่มีเวลาของวันนี้</p>
        @endforelse
    </section>
@endsection
