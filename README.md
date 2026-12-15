# HRMS Portfolio

ระบบ HR และลงเวลาสำหรับบริษัทรับเหมาก่อสร้าง พัฒนาขึ้นเพื่อใช้แทนโปรแกรม HR แบบเช่าใช้

> ข้อมูลทั้งหมดใน repo นี้เป็นข้อมูลสมมติ ชื่อบริษัท โดเมน เซิร์ฟเวอร์ ชื่อโครงการ และชื่อบุคคลถูกแทนด้วยชื่อสมมติแล้ว (Acme Construction, example.com, โครงการ Alpha–Foxtrot)

| โฟลเดอร์ | คืออะไร |
|---|---|
| `hrms/` | เว็บระบบ HR — Laravel 12 + Filament 4: พนักงาน ผังองค์กร กะ/วันหยุด ลงเวลา (เครื่องสแกน ZKTeco/ADMS, GPS + สแกนใบหน้า) ลา OT สายอนุมัติ แดชบอร์ดผู้บริหาร และหน้าพนักงานผ่าน LINE LIFF |
| `liff-design/` | แบบหน้าจอ LIFF (ไฟล์ FigCraft + mockup HTML) |
| `hr-scan/` | ตัวดึงข้อมูลจากระบบ HR เดิม (Node.js + Playwright) ส่งรายงานเข้า LINE และส่งต่อเข้าระบบใหม่ |
| `docs/` | เอกสารออกแบบระบบ แผนงาน และแผนทดสอบ |

## รัน `hrms/` บนเครื่อง

```bash
cd hrms
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder
php artisan serve
```

ทดสอบ: `php artisan test` (ต้องเปิด PHP extension `intl`)
