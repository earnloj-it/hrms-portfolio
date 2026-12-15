#!/bin/bash
# รันครั้งเดียวบน server หลังใส่ค่า DB_* ใน .env แล้ว:
#   cd ~/domains/hr.example.com/acme-hrms && bash deploy/first-setup.sh
set -e
cd "$(dirname "$0")/.."

if ! grep -q '^DB_CONNECTION=mysql' .env || ! grep -q '^DB_PASSWORD=.' .env; then
  echo "ยังไม่ได้ตั้ง DB_CONNECTION=mysql / DB_DATABASE / DB_USERNAME / DB_PASSWORD ใน .env" >&2
  exit 1
fi

php artisan config:clear
php artisan migrate --force
php artisan db:seed --force                      # roles/permissions + เครื่องสแกนทดลอง NYU7261001539
php artisan hr:create-admin it@example.com --name="IT Admin" || true

# มี DB แล้ว → ย้าย session/cache กลับไปใช้ database ตามค่าเริ่มต้นของ Laravel
sed -i 's/^SESSION_DRIVER=.*/SESSION_DRIVER=database/; s/^CACHE_STORE=.*/CACHE_STORE=database/' .env

php artisan filament:assets
php artisan optimize
echo "เสร็จ — รหัสผ่านชั่วคราวของแอดมิน: storage/app/private/first-admin-password.txt (อ่านแล้วลบ)"
