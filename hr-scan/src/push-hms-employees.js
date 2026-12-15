// Push employee master → adms (hms_employees)
// ดึง tree พนักงานจาก Legacyhr (fetch-employees.js เดิม) แล้ว POST ขึ้น adms
// รันรายวันผ่าน Task Scheduler (run-hms-sync.bat) — แยก task จากรายงานสแกนนิ้ว 09:15
//
// .env ที่ต้องมีเพิ่ม: ADMS_HMS_TOKEN (ตรงกับ HMS_SYNC_TOKEN ฝั่ง adms)
// optional: ADMS_BASE (default https://adms.example.com)
require('dotenv').config({ path: require('path').join(__dirname, '..', '.env') });
const dayjs = require('dayjs');

const { openBrowserAndLogin } = require('./login');
const { fetchEmployees } = require('./fetch-employees');

const ADMS_BASE = (process.env.ADMS_BASE || 'https://adms.example.com').replace(/\/+$/, '');
const ADMS_HMS_TOKEN = process.env.ADMS_HMS_TOKEN || '';
const DRY_RUN = process.env.DRY_RUN === 'true' || process.argv.includes('--dry-run');

// กันข้อมูลเพี้ยน: ถ้า scrape ได้น้อยผิดปกติ ไม่ push (ฝั่ง adms มี guard ซ้ำอีกชั้นที่ 20)
const MIN_EMPLOYEES = parseInt(process.env.HMS_MIN_EMPLOYEES || '20', 10);

(async () => {
  console.log('━'.repeat(60));
  console.log(`🕘 ${dayjs().format('YYYY-MM-DD HH:mm:ss')} — HMS employee sync → adms`);
  console.log(`   Target: ${ADMS_BASE}/api/hms/employees/push  | Dry-run: ${DRY_RUN}`);
  console.log('━'.repeat(60));

  if (!ADMS_HMS_TOKEN && !DRY_RUN) {
    console.error('❌ ต้องตั้ง ADMS_HMS_TOKEN ใน .env');
    process.exit(1);
  }

  let browser;
  try {
    const session = await openBrowserAndLogin({ headless: true });
    browser = session.browser;

    const employees = await fetchEmployees({ ctx: session.ctx });
    if (employees.length < MIN_EMPLOYEES) {
      throw new Error(`ได้พนักงานแค่ ${employees.length} คน (< ${MIN_EMPLOYEES}) — tree อาจโหลดไม่ครบ ไม่ push`);
    }

    const payload = {
      employees: employees.map((e) => ({
        empId: e.empId,
        fullName: e.fullName,
        dept: e.dept || null,
        type: e.type || null,
      })),
    };

    if (DRY_RUN) {
      console.log(`🟡 [DRY_RUN] would push ${payload.employees.length} employees. ตัวอย่าง 5 คนแรก:`);
      payload.employees.slice(0, 5).forEach((e) => console.log(`   ${e.empId}  ${e.fullName}  | ${e.dept || '-'} | ${e.type || '-'}`));
      return;
    }

    const res = await fetch(`${ADMS_BASE}/api/hms/employees/push`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        Authorization: `Bearer ${ADMS_HMS_TOKEN}`,
      },
      body: JSON.stringify(payload),
    });

    const body = await res.text();
    if (!res.ok) {
      throw new Error(`adms ตอบ ${res.status}: ${body.slice(0, 300)}`);
    }

    const j = JSON.parse(body);
    console.log(`✅ push สำเร็จ: received=${j.received} created=${j.created} updated=${j.updated} inactivated=${j.inactivated}`);
    if (j.owner_match) {
      console.log(`   owner match: auto=${j.owner_match.applied} ตรงอยู่แล้ว=${j.owner_match.ok} รอรีวิว=${j.owner_match.review}`);
      if (j.owner_match.review > 0) {
        console.log(`   → รีวิวที่ ${ADMS_BASE}/assets/it/hms-review`);
      }
    }
  } catch (e) {
    console.error(`❌ HMS sync ล้มเหลว: ${e.message}`);
    process.exitCode = 1;
  } finally {
    if (browser) await browser.close().catch(() => {});
  }
})();
