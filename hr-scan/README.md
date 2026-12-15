# HR Scan LINE — ส่งรายงานสแกนนิ้วเข้ากลุ่ม LINE อัตโนมัติ

ดึงข้อมูลสแกนนิ้วจาก legacyhr.example แล้วส่งสรุปเข้ากลุ่ม LINE ทุกวัน 09:15

## 🚀 Quick Start

### 1) ติดตั้ง Node.js
ดาวน์โหลด LTS จาก https://nodejs.org แล้วติดตั้ง (ค่า default ทั้งหมด)

### 2) Setup project
เปิด PowerShell ที่โฟลเดอร์นี้ แล้วรัน:
```powershell
.\setup.ps1
```
สคริปต์จะ:
- ติดตั้ง dependencies (`playwright`, `xlsx`, `dayjs`, `dotenv`)
- ติดตั้ง Chromium headless
- สร้างไฟล์ `.env` จาก template
- สร้างโฟลเดอร์ `data/` และ `logs/`

### 3) ตั้งค่า LINE bot
1. ไปที่ https://developers.line.biz/console/
2. สร้าง Provider → Channel (ประเภท Messaging API)
3. คัดลอก **Channel access token (long-lived)** ใน Messaging API tab
4. **เชิญ bot เข้ากลุ่ม HR** ที่จะรับรายงาน
5. หา **Group ID:**
   ```
   node src\get-group-id.js
   ```
   ทำตามคำแนะนำที่ขึ้นมา (ใช้ webhook.site แค่ครั้งเดียว)
6. เปิดไฟล์ `.env` → กรอก `LINE_CHANNEL_TOKEN` และ `LINE_GROUP_ID`

### 4) Login legacyhr ครั้งแรก
```powershell
npm run login
```
จะเปิด browser ให้ login ด้วยมือ (ปลอดภัยกว่าเก็บ password ใน script)
เสร็จแล้วกด Enter ที่ terminal → script จะเก็บ session ลง `auth.json`

### 5) ทดสอบก่อนส่งจริง (dry-run)
```powershell
npm run dry-run
```
จะดึงข้อมูล + แสดงข้อความตัวอย่างใน terminal โดย**ไม่ส่ง LINE**

### 6) ตั้ง Task Scheduler (รันอัตโนมัติ 09:15)
เปิด PowerShell **as Administrator** แล้วรัน:
```powershell
.\install-task.ps1
```

ทดสอบ task ทันที:
```powershell
Start-ScheduledTask -TaskName "HR-Scan-LINE-Daily"
```

## 📁 โครงสร้างโปรเจค
```
.
├── src/
│   ├── login-setup.js   # one-time login → auth.json
│   ├── fetch.js         # Playwright download Excel
│   ├── parse.js         # Excel → JSON
│   ├── format.js        # JSON → ข้อความไทย
│   ├── line.js          # LINE Messaging API push
│   ├── run.js           # main entry
│   └── get-group-id.js  # helper หา Group ID
├── data/                # Excel ที่ download ทุกวัน
├── logs/                # log จาก Task Scheduler
├── .env                 # ค่า config (กรอกเอง — อย่า commit)
├── auth.json            # legacyhr session (กรอกเอง — อย่า commit)
├── package.json
├── run.bat              # Task Scheduler entry
├── setup.ps1            # one-time setup
└── install-task.ps1     # สร้าง task scheduler
```

## ⚙️ การปรับแต่ง (.env)

| ตัวแปร | ค่า default | คำอธิบาย |
|--------|------------|---------|
| `HMS_BASE` | `https://acme.legacyhr.example` | URL legacyhr |
| `LINE_CHANNEL_TOKEN` | — | Channel access token จาก LINE Developer Console |
| `LINE_GROUP_ID` | — | Group ID ที่จะส่งเข้า |
| `LATE_CUTOFF` | `08:00` | เวลาที่ถือว่าสาย (HH:MM) |
| `REPORT_DATE` | `today` | `today` = วันนี้, `yesterday` = เมื่อวาน |
| `DRY_RUN` | `false` | `true` = ไม่ส่ง LINE จริง |

## 👥 HMS employee sync → adms (เพิ่ม 14/7/2569)

Push รายชื่อพนักงาน (tree `/organization/organization-employee`) ขึ้น `adms.example.com` → ตาราง `hms_employees`
ใช้แมปผู้ถือครองทรัพย์สิน IT (`/assets/it/hms-review`) + เป็น master พนักงานสำหรับระบบ PR/HR ในอนาคต

```powershell
npm run hms-sync-dry   # ทดสอบ: login + scrape ไม่ push
npm run hms-sync       # push จริง
```

- Task Scheduler: `HMS-Employee-Sync-Daily` ทุกวัน 08:45 (`run-hms-sync.bat` → `logs\hms-sync.log`)
- `.env`: `ADMS_BASE` + `ADMS_HMS_TOKEN` (ต้องตรงกับ `HMS_SYNC_TOKEN` ฝั่ง adms)
- กันข้อมูลเพี้ยน: ได้ต่ำกว่า 20 คน = ไม่ push (ฝั่ง adms มี guard ซ้ำ ไม่ mark ลาออกถ้า payload เล็ก)

## 🏢 เส้นดึงข้อมูล ACME-HRMS (ชั่วคราว จนกว่าจะเริ่มใช้ ACME-HRMS จริงปี 2027)

ดึงข้อมูลจาก LegacyHR ทุกวัน 09:25 เข้า `https://hr.example.com` — แยกจากรายงาน LINE (`src/run.js`) ทั้งหมด ล้มก็ไม่กระทบ LINE
พนักงาน · วันหยุดบริษัท · วันทำงาน/วันหยุดรายคน · สแกน · ใบลา · ยอดสาย/ขาดของรอบ

- โค้ด: `src/acmehrms/` · ทดสอบ: `node test/acmehrms.test.js` · log: `logs\acmehrms-sync.log`
- Task Scheduler: `ACMEHRMS-LegacyHR-Sync` (`install-acmehrms-task.ps1`)
- `.env`: `ACMEHRMS_TOKEN` (= `HRSCAN_TOKEN` ฝั่ง server); optional `ACMEHRMS_BASE`
- ลองโดยไม่บันทึก: `node src/acmehrms/sync.js --dry-run` · เฉพาะบางส่วน: `--only=leaves,scans` · สแกนย้อนหลัง: `--from=2026-11-01`
- **ตัดทิ้ง**: ปิดสวิตช์ในหน้ากฎบริษัทของ ACME-HRMS → `Unregister-ScheduledTask -TaskName ACMEHRMS-LegacyHR-Sync` → ลบ `src/acmehrms/`, `test/acmehrms.test.js`, `run-acmehrms-sync*`, `install-acmehrms-task.ps1`, `ACMEHRMS_TOKEN` (รายละเอียด `acme-hrms/docs/legacyhr-bridge.md`)

## 🛠️ Troubleshooting

**Login session หมดอายุ?**
```powershell
npm run login
```

**ลองรันเอง (ไม่รอ scheduler):**
```powershell
npm start
```

**ถ้าดึงข้อมูลไม่ได้:** ระบบส่ง alert รายละเอียด error ให้ admin (`LINE_ADMIN_USER_ID`) + แจ้งกลุ่ม
"⚠️ ไม่สามารถดึงข้อมูลสแกนนิ้ววันที่ … ได้" **1 ครั้งต่อวัน** (กันไว้ด้วยไฟล์ `logs\.group-fail-notice-YYYY-MM-DD`
ลบไฟล์นี้ถ้าต้องการให้แจ้งซ้ำ) — ไม่แจ้งกลุ่มตอน dry-run / ส่งย้อนหลัง

**ส่งรายงานย้อนหลัง (วันที่ระบบขัดข้อง):**
```powershell
node src/run.js --date=2026-09-22 --dry-run   # ดูก่อน
node src/run.js --date=2026-09-22             # ส่งจริง
```
ใช้ข้อมูลสแกนทั้งวัน + ท้ายข้อความจะเขียนว่า "ส่งย้อนหลัง"

**ดู log:**
```
type logs\run.log
```

**Test parse ไฟล์ที่ download แล้ว (ไม่ดึงใหม่):**
```powershell
npm run test-parse
```

## ⚠️ ความปลอดภัย
- `.env` และ `auth.json` มีข้อมูล sensitive — **อย่า** commit เข้า git, **อย่า** share
- ทั้ง 2 ไฟล์ ควรตั้ง permission ให้ user เฉพาะตัว
- session ใน `auth.json` อายุประมาณ 1-2 สัปดาห์ ถ้าหมด → รัน `npm run login` ใหม่

## 🔄 ถ้า legacyhr อัปเดต UI
Selectors อยู่ที่ `src/fetch.js` — เปิดดูที่ `searchBtn`, `excelTrigger`, `excelMenuItem`
หรือดูเอกสาร project ใน Obsidian: `01_Projects/งาน/HR-Scan-นิ้ว-Auto-LINE.md`
