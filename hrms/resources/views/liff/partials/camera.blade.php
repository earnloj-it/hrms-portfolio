{{--
    กรอบกล้องหน้าในหน้า LIFF: ภาพสดอยู่ในวงรี พอกดปุ่มส่งฟอร์มจะจับภาพ 1 เฟรมใส่ช่องไฟล์ selfie แล้วส่งตามปกติ
    เปิดกล้องสดไม่ได้ (ไม่อนุญาต / LINE รุ่นเก่า) = แสดงช่องถ่ายภาพด้วยแอปกล้องแทน · ต้องอยู่ใน <form> ที่มีปุ่ม submit
--}}
<div class="cam" id="cam">
    <video autoplay playsinline muted aria-label="ภาพจากกล้องหน้า"></video>
</div>
<p class="muted" id="cam-hint" role="status" style="text-align:center;margin:0 0 4px">กำลังเปิดกล้อง…</p>
<div id="cam-fallback" hidden>
    <div class="note bad" style="margin:0 0 12px">เปิดกล้องไม่ได้ กรุณาอนุญาตให้ LINE ใช้กล้อง แล้วเปิดหน้านี้ใหม่</div>
    <div class="row"><span>iPhone</span><b>ตั้งค่า › LINE › กล้อง</b></div>
    <div class="row"><span>Android</span><b>ตั้งค่า › แอป › LINE › สิทธิ์</b></div>
    <label for="selfie" style="margin-top:12px">หรือถ่ายภาพด้วยแอปกล้องแทน</label>
</div>
<input id="selfie" type="file" name="selfie" accept="image/*" capture="user" hidden>
<style>
    .cam { margin: 4px auto 12px; width: 200px; height: 250px; border-radius: 50%; border: 3px solid var(--hr); background: var(--hr-pale); overflow: hidden; }
    .cam video { width: 100%; height: 100%; object-fit: cover; transform: scaleX(-1); }
</style>
<script>
    (() => {
        const cam = document.getElementById('cam'), video = cam.querySelector('video'), hint = document.getElementById('cam-hint');
        const file = document.getElementById('selfie'), form = file.form;
        const fallback = () => { cam.hidden = hint.hidden = true; document.getElementById('cam-fallback').hidden = false; file.hidden = false; file.required = @json($required ?? true); };
        if (! navigator.mediaDevices?.getUserMedia) { fallback(); return; }
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 800 } }, audio: false })
            .then((stream) => { video.srcObject = stream; hint.textContent = @json($hint); })
            .catch(fallback);
        form.addEventListener('submit', (event) => {
            if (! video.srcObject || file.files.length) return;   // ทางสำรอง หรือจับภาพแล้ว: ส่งตามปกติ
            event.preventDefault();
            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth; canvas.height = video.videoHeight;
            canvas.getContext('2d').drawImage(video, 0, 0);
            canvas.toBlob((blob) => {
                const data = new DataTransfer();
                data.items.add(new File([blob], 'face.jpg', { type: 'image/jpeg' }));
                file.files = data.files;
                form.requestSubmit(event.submitter);   // ส่งซ้ำพร้อมปุ่มที่กด (เข้างาน/ออกงาน)
            }, 'image/jpeg', 0.9);
        });
    })();
</script>
