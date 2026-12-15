<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>กำลังเปิด · ACME HR</title>
    {{-- หน้านี้ไม่ใช้ layout: ไม่รอฟอนต์และสไตล์ทั้งชุด เพื่อให้เริ่มยืนยันตัวกับ LINE เร็วที่สุด --}}
    <link rel="preconnect" href="https://api.line.me">
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-content: center; gap: 6px; padding: 24px; background: #f5f4f3; color: #1f1d1e; font: 16px/1.5 system-ui, sans-serif; text-align: center; }
        p { margin: 0; }
        .muted { font-size: .82rem; color: #6b6468; }
        .error { color: #b42318; }
    </style>
    <script charset="utf-8" src="https://static.line-scdn.net/liff/edge/2/sdk.js"></script>
</head>
<body>
    <p id="status" role="status">กำลังยืนยันตัวตนกับ LINE…</p>
    <p class="muted">หน้านี้ใช้ได้เมื่อเปิดจากแอป LINE เท่านั้น</p>
    <script>
        (async () => {
            const status = document.getElementById('status');
            try {
                await liff.init({ liffId: @json($liffId) });
                if (! liff.isLoggedIn()) { liff.login({ redirectUri: location.href }); return; }
                const response = await fetch(@json(route('liff.session')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                    body: JSON.stringify({ id_token: liff.getIDToken() }),
                });
                if (! response.ok) { throw new Error((await response.json().catch(() => ({}))).message || 'ยืนยันตัวตนไม่สำเร็จ'); }
                location.replace((await response.json()).linked ? @json($next) : @json(route('liff.link')));
            } catch (error) {
                status.className = 'error';
                status.textContent = (error.message || 'เปิดหน้าไม่สำเร็จ') + ' — กรุณาปิดหน้านี้แล้วเปิดใหม่จากเมนูในแชต';
            }
        })();
    </script>
</body>
</html>
