// Employee master จาก /organization/organization-employee
// ใช้ ctx จาก login.js
//
// ORGJSON 18/11/2569: Legacyhr เปลี่ยนหน้า (ราว 12/11) — ไม่มีปุ่ม "เลือกพนักงาน" แล้ว tree โชว์บนหน้าเลย
// แต่แผนกพับไว้ → DOM scrape ได้ 0 คนทุกวัน (sync ลาออกขึ้น adms ค้าง + รายงานขาดงานโชว์ "ขาด 0")
// แก้: อ่าน JSON ที่หน้าเรียกเอง (api-web.php _action=get_list_employee_in_orgchart) — tree เดียวกับที่หน้าแสดง
// มีแต่พนักงาน active (ตรงกับตัวนับ "81/100 คน" บนหน้า) · DOM scrape เดิมเก็บไว้เป็นทางสำรอง
// ของเดิม: src/fetch-employees.js.bak-orgjson-20261118

const HMS_BASE = process.env.HMS_BASE || 'https://acme.legacyhr.example';
const EMP_PATH = '/organization/organization-employee';
const ORG_ACTION = 'get_list_employee_in_orgchart';

class SessionExpiredError extends Error {
  constructor(msg) { super(msg); this.name = 'SessionExpiredError'; this.code = 'SESSION_EXPIRED'; }
}

/** แปลง tree JSON → [{ empId, fullName, dept, type }] (fullName = "ชื่อ นามสกุล (ชื่อเล่น)" ตามรูปเดิม — adms แยกชื่อเล่นเอง) */
function parseOrgTree(payload) {
  const empMap = new Map();
  const walk = (node, dept) => {
    if (!node || typeof node !== 'object') return;
    const code = String(node.code || '');
    if (/^D\d+$/.test(code)) dept = `${code}: ${String(node.name || '').trim()}`;
    const id = String(node.employee_code || '').trim();
    if (id && !empMap.has(id)) {
      const del = node.sys_del_flag === 'Y' || node.emp_sys_del_flag === 'Y' || node.signout_flag === 'Y';
      if (!del) {
        const name = [node.employee_name, node.employee_last_name].map((s) => String(s || '').trim()).filter(Boolean).join(' ');
        const nick = String(node.employee_nickname || '').trim();
        empMap.set(id, {
          empId: id,
          fullName: nick ? `${name} (${nick})` : name,
          type: node.employee_type_code_name || node.employee_type_group_name || null,
          dept: dept || (node.department_name ? String(node.department_name).trim() : null),
        });
      }
    }
    for (const c of node.child || []) walk(c, dept);
  };
  for (const n of payload || []) walk(n, null);
  return [...empMap.values()];
}

/** ทางสำรอง: DOM scrape แบบเดิม (ใช้ได้เมื่อ tree กางอยู่) */
async function scrapeDom(page) {
  return page.evaluate(() => {
    const nodes = [...document.querySelectorAll('.label-container, li')].filter(el => el.offsetParent !== null);
    const empMap = new Map();
    let curDept = null;
    for (const el of nodes) {
      const t = (el.innerText || '').trim();
      if (!t) continue;
      const lines = t.split('\n').map((s) => s.trim()).filter(Boolean);
      const fl = lines[0] || '';
      const dm = fl.match(/^D(\d+):\s*(.+?)\s*\(\d+\)\s*$/);
      if (dm) { curDept = `D${dm[1]}: ${dm[2].trim()}`; continue; }
      const em = fl.match(/^(\d{4,6}):\s*(.+)$/);
      if (em && t.length < 200) {
        const id = em[1];
        if (empMap.has(id)) continue;
        const type = lines[1] && !/^\d{4,6}:/.test(lines[1]) && !/^D\d+:/.test(lines[1]) ? lines[1] : null;
        empMap.set(id, { empId: id, fullName: em[2].trim(), type, dept: curDept });
      }
    }
    return [...empMap.values()];
  });
}

/**
 * ดึงรายชื่อพนักงาน Active ทั้งหมด
 * Return: [{ empId, fullName, dept, type }]
 */
async function fetchEmployees({ ctx }) {
  const page = await ctx.newPage();

  try {
    // ดัก response ก่อน goto — หน้าเรียกตอนโหลด
    const orgResp = page.waitForResponse(
      (r) => (r.request().postData() || '').includes(ORG_ACTION),
      { timeout: 45000 }
    ).catch(() => null);

    console.log(`→ goto employee page`);
    await page.goto(`${HMS_BASE}${EMP_PATH}`, { waitUntil: 'domcontentloaded', timeout: 30000 });

    if (page.url().includes('/auth/login')) {
      throw new SessionExpiredError('Session legacyhr หมดอายุ');
    }

    const r = await orgResp;
    if (r) {
      try {
        const j = JSON.parse(await r.text());
        const employees = parseOrgTree(j.payload);
        console.log(`   employees=${employees.length} (orgchart json)`);
        if (employees.length) return employees;
      } catch (e) {
        console.log(`   ⚠️ อ่าน orgchart json ไม่ได้: ${e.message}`);
      }
    } else {
      console.log(`   ⚠️ ไม่เห็น ${ORG_ACTION} ภายใน 45 วิ`);
    }

    const loginModal = await page.locator('#login-form-wrapper, input[type=password]').count();
    if (loginModal > 0) {
      throw new SessionExpiredError('Session legacyhr หมดอายุ');
    }

    // ทางสำรอง: หน้าแบบเก่ามีปุ่ม "เลือกพนักงาน"
    const treeBtn = page.locator('a, button').filter({ hasText: 'เลือกพนักงาน' });
    if (await treeBtn.count()) {
      console.log(`→ open employee tree (DOM fallback)`);
      await treeBtn.first().click();
      await page.waitForTimeout(3000);
    }
    const employees = await scrapeDom(page);
    console.log(`   employees=${employees.length} (dom)`);
    return employees;
  } finally {
    await page.close();
  }
}

module.exports = { fetchEmployees, parseOrgTree, SessionExpiredError };
