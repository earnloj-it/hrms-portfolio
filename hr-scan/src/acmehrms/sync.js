// เส้นดึงข้อมูล LegacyHR → ACME-HRMS (hr.example.com) วันละครั้ง — ชั่วคราวจนกว่าจะเริ่มใช้ ACME-HRMS จริง
// วิธีตัดทิ้ง: ดู README.md หัวข้อ "เส้นดึงข้อมูล ACME-HRMS" หรือ acme-hrms/docs/legacyhr-bridge.md
//
//   node src/acmehrms/sync.js                     ทุกส่วน
//   node src/acmehrms/sync.js --only=leaves,scans เฉพาะบางส่วน
//   node src/acmehrms/sync.js --from=2026-11-01   สแกนย้อนหลังตั้งแต่วันที่
//   node src/acmehrms/sync.js --dry-run           ดึงจริง ส่งให้ server ตรวจ แต่ไม่บันทึก
// .env: ACMEHRMS_TOKEN (= HRSCAN_TOKEN ฝั่ง server), optional ACMEHRMS_BASE
const path = require('path');
require('dotenv').config({ path: path.join(__dirname, '..', '..', '.env') });
const dayjs = require('dayjs');
const { openBrowserAndLogin } = require('../login');
const collect = require('./collect');

const args = process.argv.slice(2);
const opt = (name) => (args.find((a) => a.startsWith(`--${name}=`)) || '').split('=').slice(1).join('=');
const DRY = args.includes('--dry-run');
const ONLY = opt('only') ? opt('only').split(',') : null;
const BASE = (process.env.ACMEHRMS_BASE || 'https://hr.example.com').replace(/\/+$/, '');
const TOKEN = process.env.ACMEHRMS_TOKEN || '';
const MAX_BACKFILL_DAYS = 31;

async function api(method, route, body) {
  const res = await fetch(`${BASE}/api/legacyhr/${route}`, {
    method,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', Authorization: `Bearer ${TOKEN}` },
    body: body ? JSON.stringify(body) : undefined,
    signal: AbortSignal.timeout(180000),
  });
  const text = await res.text();
  let json = {};
  try { json = JSON.parse(text); } catch { /* ไม่ใช่ JSON */ }
  if (!res.ok) throw new Error(`ACME-HRMS ตอบ ${res.status}: ${(json.message || text).slice(0, 300)}`);
  return json;
}
const send = (part, data, from = null, to = null) => api('POST', 'sync', { part, data, from, to, dry_run: DRY });

(async () => {
  console.log('━'.repeat(60));
  console.log(`🏢 ${dayjs().format('YYYY-MM-DD HH:mm:ss')} — LegacyHR → ACME-HRMS ${DRY ? '(dry-run) ' : ''}${BASE}`);
  if (!TOKEN) { console.log('ℹ️  ไม่มี ACMEHRMS_TOKEN → ไม่ทำอะไร'); return; }

  const status = await api('GET', 'status');
  if (!status.enabled) { console.log('🛑 ปิดการดึงข้อมูลจาก LegacyHR แล้ว (หน้ากฎบริษัท) → จบ'); return; }

  const today = dayjs();
  const ymd = (d) => d.format('YYYY-MM-DD');
  const { browser, ctx } = await openBrowserAndLogin({ headless: true });
  const failed = [];
  // แต่ละส่วนล้มแยกกัน — ลองซ้ำ 1 ครั้ง (หน้า LegacyHR โหลดช้าเป็นระยะ)
  const part = async (name, run) => {
    if (ONLY && !ONLY.includes(name)) return;
    for (let attempt = 1; attempt <= 2; attempt++) {
      try { await run(); return; } catch (e) {
        console.error(`   ⚠️  ${name} ครั้งที่ ${attempt}: ${(e.message || '').split('\n')[0]}`);
        if (attempt === 2) failed.push(name);
      }
    }
  };
  const log = (name, res) => console.log(`   ✅ ${name}: ${JSON.stringify(res.counts)}${res.message ? `\n      ${res.message.replace(/\n/g, '\n      ')}` : ''}`);

  try {
    await part('employees', async () => log('employees', await send('employees', await collect.employees(ctx))));

    await part('holidays', async () => {
      const year = today.year();
      const rows = await collect.holidays(ctx, year);
      if (!rows.length) throw new Error('ไม่ได้วันหยุดเลย');
      log('holidays', await send('holidays', rows, `${year}-01-01`, `${year}-12-31`));
    });

    await part('schedule', async () => {
      // เดือนนี้กับเดือนก่อนดึงซ้ำทุกวัน (HR แก้ย้อนหลังได้) + เดือนของปีนี้ที่ยังไม่มี + เดือนหน้าถ้า LegacyHR เปิดแล้ว
      const months = new Set([ymd(today.subtract(1, 'month').startOf('month')).slice(0, 7), today.format('YYYY-MM'), today.add(1, 'month').startOf('month').format('YYYY-MM')]);
      for (let m = today.startOf('year'); m.isBefore(today); m = m.add(1, 'month')) if (!status.schedule_months.includes(m.format('YYYY-MM'))) months.add(m.format('YYYY-MM'));
      for (const { month, rows } of await collect.schedule(ctx, [...months].sort())) {
        if (!rows.length) { console.log(`   – schedule ${month}: LegacyHR ยังไม่เปิดเดือนนี้`); continue; }
        log(`schedule ${month}`, await send('schedule', rows, `${month}-01`, dayjs(`${month}-01`).endOf('month').format('YYYY-MM-DD')));
      }
    });

    // สแกน: ตั้งแต่วันก่อนวันล่าสุดที่มี (วันล่าสุดมักยังไม่ครบวัน) ถึงวันนี้ — เครื่องปิดหลายวันก็ตามเก็บได้ครบ
    const last = status.last_scan ? dayjs(status.last_scan) : today.subtract(7, 'day');
    let from = opt('from') ? dayjs(opt('from')) : last.subtract(1, 'day');
    if (!opt('from') && today.diff(from, 'day') > MAX_BACKFILL_DAYS) from = today.subtract(MAX_BACKFILL_DAYS, 'day');
    await part('scans', async () => {
      const rows = await collect.scans(ctx, ymd(from), ymd(today));
      for (let i = 0; i === 0 || i < rows.length; i += 10000) log('scans', await send('scans', rows.slice(i, i + 10000), ymd(from), ymd(today)));
    });

    await part('leaves', async () => {
      const years = today.month() === 0 ? [today.year() - 1, today.year()] : [today.year()];
      for (const year of years) log(`leaves ${year}`, await send('leaves', await collect.leaves(ctx, year), `${year}-01-01`, `${year}-12-31`));
    });

    await part('cycle', async () => {
      if (!status.cycle) return;
      log('cycle', await send('cycle', await collect.cycle(ctx, status.cycle.from, status.cycle.to), status.cycle.from, status.cycle.to));
    });

    await part('finish', async () => log('finish', await send('finish', [], ymd(from), ymd(today))));
  } finally {
    await browser.close().catch(() => {});
  }
  if (failed.length) { console.error(`❌ ล้มเหลว: ${failed.join(', ')}`); process.exitCode = 1; } else console.log('✅ ครบทุกส่วน');
})().catch((e) => { console.error(`❌ ${e.message}`); process.exit(1); });
