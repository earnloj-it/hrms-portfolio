#!/bin/bash
# รันบน server หลังแตกไฟล์โค้ดรอบใหม่:  bash deploy/update.sh
set -e
cd "$(dirname "$0")/.."

# กัน .env ถูกเซฟทับด้วยฉบับเก่า (เคยเกิด 17/9/2569) — ถ้า DB_* หายให้หยุดก่อน cache ค่าผิด
for key in DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD; do
  grep -q "^${key}=." .env || { echo ".env: ${key} หาย/ถูก comment — แก้ก่อน (ดู .env.bak-*)" >&2; exit 1; }
done
grep -q '^DB_CONNECTION=mysql' .env || { echo ".env: DB_CONNECTION ต้องเป็น mysql" >&2; exit 1; }

# โฮสต์ปิด proc_open → composer scripts ล้ม ให้รันเอง
composer install --no-dev -o --no-interaction >/dev/null 2>&1 || true
php artisan package:discover >/dev/null

php artisan config:clear >/dev/null
php artisan migrate --force
php artisan db:seed --force   # roles/สิทธิ์ใหม่ + ประเภทการลาตั้งต้น (idempotent)
rm -f public/css/app/pb-theme*.css public/js/app/pb-date*.js   # ชื่อไฟล์ธีมมี hash ของเนื้อหา — ลบรุ่นเก่าก่อน publish ใหม่
php artisan filament:assets >/dev/null
php artisan optimize >/dev/null
echo "update เสร็จ"
