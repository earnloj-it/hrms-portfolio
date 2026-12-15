---
version: 1
slug: "acme-hrms-resources-views-liff-home-blade-php"
primary_target: "acme-hrms/resources/views/liff/home.blade.php"
related_targets: ["acme-hrms/resources/views/liff/layout.blade.php"]
---

# HR LIFF — หน้าแรกและสไตล์กลาง

Scope: หน้าจอพนักงานใน LINE (`/liff/*`), mobile-first, mode: operate. ผู้ใช้หลักคือพนักงานออฟฟิศ ใช้ในร่ม.
Job: เห็นสถานะวันนี้และเรื่องที่ต้องติดตามในจอแรก แล้วไปเมนูที่ต้องการ.
ผู้ใช้เลือกแบบ A "บัตรพนักงาน" (5 ธ.ค. 2569) และขอให้บัตรไล่สีชมพู→ขาว. ข้อติของเดิม: เรียบเหมือนแบบฟอร์ม, แถบชมพูทึบบนแรงไป, เมนูไม่น่ากด.

## Direction contract

THESIS: หน้าแรกคือบัตรพนักงานของคุณ ไม่ใช่แบบฟอร์ม — ชมพูบานเย็นเป็นวัตถุชิ้นเดียว (บัตร) ไม่ใช่แถบหัวเต็มจอ; ปฏิเสธแถบสีทึบ + กล่องข้อความซ้อนกัน.
OWN-WORLD: พื้นอมชมพู #F7EFF2, การ์ดขาวมุม 20px เส้นขอบ #EADDE2, ชมพู #C2185B/#8E0F41 เฉพาะสิ่งที่กดได้และบัตร, ฟอนต์ Prompt, ไอคอนเส้น 1.75 วาดเอง, เม็ดยา (pill) สำหรับสถานะ/ตัวนับ.
STORY: เปิดมาเห็นว่าเป็นของฉัน → วันนี้เข้าออกกี่โมง สถานะอะไร → มีอะไรต้องติดตาม → กดเมนู.
FIRST VIEWPORT: แถวชื่อระบบ ACME HR; บัตรชมพูไล่ลงขาว มุม 24px มีรูคล้องสายและลายเส้นโค้ง: อักษรย่อ ชื่อ รหัส ฝ่าย และแผงขาว "วันนี้ เข้า–ออก + สถานะ"; ถัดไปรายการ "ต้องติดตาม"; เมนูไอคอน 4 ช่องต่อแถวพร้อมตัวเลขแจ้งเตือน; ประกาศล่าสุด.
FORM: บัตรพนักงาน (ID badge) — อันดับ 1 ของรายการที่ร่างไว้ ผู้ใช้เลือกเองจาก 3 แบบ; seed key c1259a4c. Signature move: รูคล้องสาย + ลายพิมพ์บัตร + ไล่สีชมพู→ขาว.
FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance
