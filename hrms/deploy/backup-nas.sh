#!/bin/bash
# สำรองไป NAS: โค้ด (git push ทุก branch) + ฐานข้อมูล production (mysqldump ผ่าน SSH)
# รันบนเครื่อง dev ด้วยงานตั้งเวลา ACMEHRMS-Backup-NAS ทุกวันอาทิตย์ หรือรันเอง:  bash deploy/backup-nas.sh
set -euo pipefail
cd "$(dirname "$0")/.."

NAS=//10.0.0.10/it/backup/acme-hrms
file="$NAS/db/acmehrms-$(date +%F).sql.gz"
exec >>"$NAS/backup.log" 2>&1
echo "== $(date '+%F %T') เริ่ม"

git push nas --all

# รหัสผ่านอ่านจาก .env บน server แล้วส่งผ่าน MYSQL_PWD — ไม่ผ่านเครื่องนี้และไม่โผล่ในรายการ process
ssh -p 22 -i ~/.ssh/deploy_key -o BatchMode=yes deploy@server.example.com '
  set -o pipefail
  cd ~/domains/hr.example.com/acme-hrms
  get() { grep -m1 "^$1=" .env | cut -d= -f2- | sed -e "s/^\"//" -e "s/\"\$//"; }
  MYSQL_PWD="$(get DB_PASSWORD)" mysqldump --single-transaction --no-tablespaces \
    -h "$(get DB_HOST)" -P "$(get DB_PORT)" -u "$(get DB_USERNAME)" "$(get DB_DATABASE)" | gzip
' >"$file.part"

gzip -t "$file.part"   # ไฟล์ขาดกลางทาง = ล้มตรงนี้ ไม่ทับไฟล์ดี
mv "$file.part" "$file"
echo "== $(date '+%F %T') เสร็จ $(basename "$file") $(du -h "$file" | cut -f1)"
