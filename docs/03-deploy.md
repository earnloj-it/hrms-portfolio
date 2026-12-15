# ACME-HRMS — การ deploy (hosting provider shared hosting)

## ที่ตั้ง
| | |
|---|---|
| โค้ด (local) | `F:\Claude\Projects\ระบบ HR\acme-hrms` (git, branch master) |
| เซิร์ฟเวอร์ | `ssh -p 22 -i ~/.ssh/deploy_key deploy@server.example.com` |
| แอป | `~/domains/hr.example.com/acme-hrms` |
| Web root | `~/domains/hr.example.com/public_html` — `index.php` ชี้เข้า `../acme-hrms/`, `css/ js/ fonts/` เป็น symlink ไป `../acme-hrms/public/*` (แบบเดียวกับ adms) |
| URL | https://hr.example.com/admin (หลังบ้าน Filament) · `http://hr.example.com/iclock/*` (เครื่องสแกน — HTTP ได้) |

## ข้อจำกัดของโฮสต์
- **`proc_open` ถูกปิด** → `composer install` จะ error ตอนรัน post-scripts (vendor ติดตั้งครบแล้ว) ให้รันเองต่อ:
  `php artisan package:discover && php artisan filament:assets`
- ไม่มี daemon → queue ใช้ `database` + cron `schedule:run` ทุกนาที (ยังไม่ได้เพิ่ม cron ของ hr)
- PHP CLI 8.3.30 มี intl, gd, zip, bcmath, pdo_mysql ครบ

## เครื่อง dev (Windows / XAMPP PHP 8.2)
XAMPP ไม่เปิด `intl`/`gd` — ไม่ได้แก้ php.ini กลาง ใช้ scan dir เฉพาะโปรเจกต์:
```bash
export PHP_INI_SCAN_DIR='C:\Users\user\.acmehrms-php'   # มี intl.ini: extension=intl, extension=gd
php artisan test
```

## Cron (ตั้งแล้ว 17 ก.ย. 2026)
crontab ของ user `deploy` มี 2 บรรทัด: `schedule:run` ของ **adms** และของ **hr** (ทุกนาที)
- ⚠️ **ห้ามแก้ crontab ด้วย pipe `(crontab -l; echo ...) | crontab -`** บนโฮสต์นี้ — เคยทำให้บรรทัด adms หาย ~2 นาที (15:08–15:10 17/9/2569, กู้จาก `~/crontab.bak-20260917-1508` แล้ว). ให้เขียนลงไฟล์ก่อนแล้ว `crontab <file>` และตรวจ `crontab -l` ทุกครั้ง
- งานตามเวลาใน `routes/console.php` ต้องใช้ `Schedule::call()` เท่านั้น (โฮสต์ปิด `proc_open` → `->command()` รันไม่ได้)
  - `attendance:today` ทุก 15 นาที · `attendance:nightly` 01:30 (ปิดยอดเมื่อวาน + เก็บตกย้อนหลัง 3 วัน)

## ข้อควรระวัง: ไฟล์ที่ถูกลบ
การ deploy แบบแตก tar ทับ **ไม่ลบไฟล์ที่ถูกลบใน repo** — ถ้ารอบไหนลบ class ที่ Filament auto-discover (Widgets/Pages/Resources) ต้อง `rm` บน server เองด้วย (เคยเกิด 17/9/2569: TodayOverview/TodayByDepartment)

## ขั้นตอน deploy รอบถัดไป
> ใช้ `bash deploy/update.sh` บน server แทนคำสั่งมือด้านล่างได้ (ตรวจ `.env` → migrate → seed สิทธิ์ใหม่ → optimize)

```bash
cd "F:/Claude/Projects/ระบบ HR/acme-hrms" && git archive --format=tar.gz -o /tmp/acmehrms.tgz HEAD
scp -P 22 -i ~/.ssh/deploy_key /tmp/acmehrms.tgz deploy@server.example.com:~/
# บน server:
cd ~/domains/hr.example.com/acme-hrms && tar xzf ~/acmehrms.tgz && rm ~/acmehrms.tgz
composer install --no-dev -o --no-interaction ; php artisan package:discover
php artisan migrate --force && php artisan filament:assets && php artisan optimize
```

## สถานะ (17 ก.ย. 2026)
- [x] อัปโค้ด + vendor + `.env` production (APP_KEY สร้างแล้ว, chmod 600) — `/up` 200, `/admin/login` 200
- [x] deploy M1–M3 (องค์กร/พนักงาน/สิทธิ์) — commit ล่าสุดอยู่บน server แล้ว
- [x] **DB พร้อม (17 ก.ย. 2026)**: `hrms_db` (user `hrms_db`), 24 ตาราง InnoDB, 5 roles / 31 permissions, แอดมิน `it@example.com`, เครื่อง `NYU7261001539` ลงทะเบียนแล้ว. บทเรียน: โฮสต์ default engine = **MyISAM** → บังคับ `'engine' => 'InnoDB'` ใน `config/database.php`; ใน DB มีตารางเปล่าค้างจาก พ.ค. (users, migrations 0 แถว) ลบออกแล้ว
- ~~รอ DB~~ (ขั้นตอนเดิมเก็บไว้อ้างอิง): สร้าง MySQL database + user ใน DirectAdmin → ใส่ `DB_CONNECTION=mysql, DB_HOST=localhost, DB_DATABASE, DB_USERNAME, DB_PASSWORD` ใน `.env` บน server → รัน **`bash deploy/first-setup.sh`** ครั้งเดียว ซึ่งจะ:
  migrate → seed (5 roles + สิทธิ์ + เครื่องสแกนทดลอง `NYU7261001539`) → สร้างแอดมิน `it@example.com` (รหัสชั่วคราวอยู่ใน `storage/app/private/first-admin-password.txt`, บังคับเปลี่ยนเมื่อเข้าครั้งแรก) → สลับ session/cache เป็น database → optimize
- [ ] ตั้ง Cloud Server ที่เครื่องสแกนทดลอง → Server address `hr.example.com`, port `80`, HTTPS ปิด → ดูสถานะที่เมนู ลงเวลา › เครื่องสแกน
- [ ] นำเข้าพนักงาน: export `hms_employees` จาก adms เป็น JSON → `php artisan hr:import-hms hms.json --dry-run` แล้วรันจริง
- [ ] เพิ่ม cron `schedule:run` ของ hr
