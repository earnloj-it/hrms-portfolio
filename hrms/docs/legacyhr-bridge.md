# เส้นดึงข้อมูล LegacyHR → ACME-HRMS (ชั่วคราว)

ใช้ช่วงเปลี่ยนผ่านจนกว่าจะเริ่มใช้ ACME-HRMS จริง (ปี 2027) — ทุกอย่างอยู่ในเส้นเดียว ปิด/ลบได้ทั้งเส้น

```
LegacyHR ──(อ่านอย่างเดียว)── เครื่อง IT: HRscan/src/acmehrms/sync.js ──HTTPS + token── /api/legacyhr/sync ──► ตารางปกติของระบบ
            งานตั้งเวลา ACMEHRMS-LegacyHR-Sync ทุกวัน 09:25                               app/Legacyhr/Importer.php
```

## ดึงอะไรบ้าง (วันละครั้ง)

| ส่วน | จากหน้า LegacyHR | ลงตาราง | กติกา |
|---|---|---|---|
| employees | ข้อมูลพนักงาน (ผังองค์กร) | `employees` | คนใหม่/ย้ายหน่วยงาน/พ้นสภาพเมื่อ LegacyHR ระบุ — ไม่ทับข้อมูลอื่นที่ HR กรอก |
| holidays | ตั้งค่าวันหยุดนักขัตฤกษ์ | `holidays` | เพิ่มวันที่ยังไม่มี ไม่ลบ |
| schedule | จัดการกะการทำงาน-วันหยุด | `work_schedule_days` | วันทำงาน/วันหยุดรายคนรายวัน; เดือนก่อน+เดือนนี้ทุกวัน, เดือนที่ยังไม่มีของปีนี้ดึงให้ครบ; ที่ HR ตั้งเอง (source ว่าง) ไม่ทับ |
| scans | รายงานการลงเวลา | `attendance_punches` (source=legacyhr) | ตั้งแต่วันก่อนวันล่าสุดที่มีถึงวันนี้ (เครื่องปิดหลายวันตามเก็บให้ ≤ 31 วัน) ไม่ซ้ำ |
| leaves | รายงานรายละเอียดโควตา (วันใช้จริง) + จัดการลางาน (เอกสาร) | `leave_requests` (source=legacyhr, source_ref) | ใบอนุมัติ = วันใช้จริง; รออนุมัติ/ไม่อนุมัติ/ล่วงหน้า = เอกสาร; หายจาก LegacyHR = ลบ (สำรอง JSON ใน storage/app/private) |
| cycle | รายงานผลการคำนวณเวลา | `attendance_cycle_summaries` | ยอดสาย/ขาดของรอบตัดยอด ถึงเมื่อวาน |
| finish | – | `attendance_days` | คำนวณเวลารายวันของช่วงที่ดึง (≤ 10 วัน) |

ทุกส่วนมี guard: ได้ข้อมูลน้อยผิดปกติ = ไม่เขียนทับ ผลแต่ละรอบดูที่เมนู **ลงเวลา › ดึงจาก LegacyHR** (ตาราง `legacyhr_sync_runs`)

ไม่ได้ดึง: เงินเดือน/ปกส./ค่าใช้จ่าย (LegacyHR ไม่มีตัวเลข), ใบ OT (ไม่มี), ข้อมูลส่วนตัวอ่อนไหว

## ปิดเมื่อเริ่มใช้จริง

1. **ปิดสวิตช์**: กฎบริษัท › ช่วงเปลี่ยนผ่านจาก LegacyHR › ดึงข้อมูลจาก LegacyHR ทุกวัน → ปิด (server หยุดรับทันที, เมนูหาย, ใบลา LegacyHR ที่รออนุมัติอนุมัติในระบบนี้ได้)
2. **หยุดงานตั้งเวลา** บนเครื่อง IT: `Unregister-ScheduledTask -TaskName ACMEHRMS-LegacyHR-Sync`
3. ชี้เครื่องสแกนมาที่ระบบนี้ แล้วให้ HR ตั้งวันหยุดรายคน (ตาราง `work_schedule_days` ใช้ต่อ)

ข้อมูลที่ดึงมาแล้วอยู่ในตารางปกติ ใช้ต่อได้ทุกหน้า (dashboard, ตารางเวลา, ปฏิทินลา) ไม่ต้องแก้โค้ด

## ลบโค้ดทิ้ง (หลังปิดแล้ว)

- HRscan: โฟลเดอร์ `src/acmehrms/`, `test/acmehrms.test.js`, `run-acmehrms-sync.bat`, `run-acmehrms-sync-hidden.vbs`, `install-acmehrms-task.ps1`, บรรทัด `ACMEHRMS_TOKEN` ใน `.env` (`run.js` รายงาน LINE ไม่เกี่ยวกับเส้นนี้)
- acme-hrms: โฟลเดอร์ `app/Legacyhr/`, `routes/legacyhr.php` + บรรทัดใน `bootstrap/app.php`, `app/Filament/Pages/LegacyhrSync.php` + view, `tests/Feature/LegacyhrBridgeTest.php`, ตาราง `legacyhr_sync_runs`, `HRSCAN_TOKEN` ใน `.env`, กฎ `legacyhr_sync`
- จุดที่อ้างถึงแล้วต้องเก็บ: `DailyBoard` (SyncRun), `IsApprovable::isManagedElsewhere` / `scopeAwaiting`, หมวดในหน้ากฎบริษัท
- คำสั่งนำเข้าครั้งเดียวเดิม `hr:import-hs-*`, `hr:import-hms`, `hr:import-shifts` (ไม่อยู่ในเส้นรายวัน)

## คำสั่ง

```powershell
node src/acmehrms/sync.js --dry-run            # ดึงจริง ให้ server ตรวจ ไม่บันทึก
node src/acmehrms/sync.js --only=leaves        # เฉพาะบางส่วน
node src/acmehrms/sync.js --from=2026-11-01    # สแกนย้อนหลัง
Get-Content logs\acmehrms-sync.log -Tail 40
```
