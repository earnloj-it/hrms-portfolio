// Helper: รัน script นี้แล้วเปิด ngrok ชั่วคราว
// หรือใช้วิธีง่ายกว่า — เปิด LINE bot dashboard แล้วใช้ webhook console
// แต่ถ้าไม่อยากตั้ง webhook ใช้ trick นี้:
//
// 1. เชิญ bot เข้ากลุ่ม HR
// 2. ใน LINE บอกใครก็ได้ในกลุ่มให้ส่งข้อความสุ่มหา bot (จะไม่ตอบกลับ)
// 3. ไปที่ https://developers.line.biz/console/ → channel → "Messaging API" tab
//    → คลิก "Verify" บน webhook URL → ดูตอบ
//    (ต้องตั้ง webhook URL ก่อน — ใช้ webhook.site ได้ฟรี)
//
// วิธีง่ายที่สุดสำหรับ Group ID:
// 1. ไปที่ webhook.site → คัดลอก URL
// 2. ใส่ URL นั้นใน LINE Developer Console → Messaging API → Webhook URL → save + Use webhook = on
// 3. เชิญ bot เข้ากลุ่ม HR
// 4. ส่งข้อความอะไรก็ได้ในกลุ่ม
// 5. ที่ webhook.site จะเห็น payload มี "source": { "type": "group", "groupId": "Cxxxxx..." }
// 6. คัดลอก groupId มาวางใน .env

console.log(`
🔍 หา LINE Group ID — 4 ขั้นง่าย:

1) เปิด https://webhook.site → คัดลอก URL ที่ได้
2) ที่ LINE Developer Console → channel ของคุณ → Messaging API:
   - Webhook URL: วาง URL จาก webhook.site
   - Use webhook: เปิด
3) เชิญ bot เข้ากลุ่ม HR แล้วพิมพ์อะไรก็ได้ในกลุ่ม
4) กลับมาที่ webhook.site จะเห็น JSON:
   "source": {
     "type": "group",
     "groupId": "C12345abcdef..."   ← copy ค่านี้
   }

→ วางใน .env: LINE_GROUP_ID=C12345abcdef...

หลังได้แล้ว → ปิด webhook ที่ LINE console ได้เลย (ใช้แค่จับครั้งเดียว)
`);
