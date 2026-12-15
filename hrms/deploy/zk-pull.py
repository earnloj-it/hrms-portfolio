"""ดึงสแกนจากเครื่อง ZKTeco ในสำนักงาน (pyzk อ่านอย่างเดียว) แล้วส่งเข้า ACME-HRMS ทาง /iclock/cdata แบบเดียวกับที่เครื่องส่งเอง

ชั่วคราว: เครื่องยังชี้ Cloud Server ไป LegacyHR จึงต้องดึงจากเครื่อง IT แทน
เมื่อเริ่มใช้จริง ให้ตั้ง Cloud Server ของเครื่องมาที่ระบบนี้ แล้วลบไฟล์นี้และงานตั้งเวลา ACMEHRMS-ZK-Pull
ต้องลงทะเบียน SN ของเครื่องที่หน้า "เครื่องสแกน" ก่อน ไม่อย่างนั้น server จะตอบ 403

รัน:  python deploy/zk-pull.py [ip] [url]
ติดตั้งครั้งแรก: python -m pip install --target storage/app/zk-pylib pyzk
บันทึก: storage/logs/zk-pull.log
"""
import logging
import sys
import urllib.request
from datetime import datetime, timedelta
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / 'storage/app/zk-pylib'))  # pyzk อยู่ในโฟลเดอร์โปรเจกต์ ไม่ลง Python ของเครื่อง
from zk import ZK  # noqa: E402

IP = sys.argv[1] if len(sys.argv) > 1 else '10.0.0.20'
URL = (sys.argv[2] if len(sys.argv) > 2 else 'https://hr.example.com').rstrip('/')
DAYS = 3        # ส่งซ้ำย้อนหลังทุกรอบ เผื่อรอบก่อนพลาด — server ไม่เก็บซ้ำ (device_sn + pin + เวลา)
CHUNK = 1000    # server ถือว่า body เกิน 64KB เป็นรูป ไม่บันทึก (1,000 บรรทัด ≈ 35KB)

logging.basicConfig(filename=ROOT / 'storage/logs/zk-pull.log',
                    format='%(asctime)s %(message)s', level=logging.INFO, encoding='utf-8')
try:
    conn = ZK(IP, port=4370, timeout=30, ommit_ping=True).connect()
    try:
        sn = conn.get_serialnumber()
        since = datetime.now() - timedelta(days=DAYS)
        # pyzk: status = วิธียืนยัน (1 นิ้ว, 15 หน้า), punch = เข้า/ออก → ATTLOG: PIN, เวลา, เข้า/ออก, วิธียืนยัน, workcode
        lines = [f'{a.user_id}\t{a.timestamp:%Y-%m-%d %H:%M:%S}\t{a.punch}\t{a.status}\t0'
                 for a in conn.get_attendance() if a.timestamp >= since]
    finally:
        conn.disconnect()

    for i in range(0, len(lines), CHUNK):
        chunk = lines[i:i + CHUNK]
        req = urllib.request.Request(f'{URL}/iclock/cdata?SN={sn}&table=ATTLOG', data='\n'.join(chunk).encode(),
                                     headers={'Content-Type': 'text/plain'})
        with urllib.request.urlopen(req, timeout=60) as res:
            reply = res.read().decode().strip()
        if reply != f'OK: {len(chunk)}':
            raise RuntimeError(f'server ตอบ {reply!r} (ส่ง {len(chunk)} บรรทัด)')
    logging.info(f'{IP} SN={sn} ส่ง {len(lines)} รายการ ({DAYS} วันล่าสุด) → {URL}')
except Exception:
    logging.exception(f'{IP} → {URL} ล้มเหลว')
    sys.exit(1)
