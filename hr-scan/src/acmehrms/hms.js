// เรียก API อ่านข้อมูลของ LegacyHR ตัวเดียวกับที่หน้าเว็บเรียกเอง (อ่านอย่างเดียว)
// วิธี: เปิดหน้า → จับ request จริงของหน้านั้น → ยิงซ้ำโดยเปลี่ยนเฉพาะช่วงวันที่/ตัวกรอง
const HMS_BASE = process.env.HMS_BASE || 'https://acme.legacyhr.example';
const DROP_HEADERS = new Set(['host', 'content-length', 'cookie', 'connection', 'accept-encoding']);

/**
 * @param act  ฟังก์ชันที่ต้องทำบนหน้าก่อนที่หน้าเว็บจะเรียก action นั้น (เช่น กดค้นหา)
 * @returns (patch) => payload
 */
async function connect(ctx, { path, action, act }) {
  const page = await ctx.newPage();
  try {
    const waiting = page.waitForRequest(
      (r) => r.url().includes('api-web.php') && (r.postData() || '').includes(`"_action":"${action}"`),
      { timeout: 60000 },
    );
    waiting.catch(() => {}); // กัน unhandled ถ้า goto ล้มก่อน
    await page.goto(`${HMS_BASE}${path}`, { waitUntil: 'domcontentloaded', timeout: 45000 });
    if (page.url().includes('/auth/login')) throw new Error('Session legacyhr หมดอายุ');
    if (act) await act(page);
    const request = await waiting;
    const url = request.url();
    const body = JSON.parse(request.postData());
    const headers = Object.fromEntries(Object.entries(await request.allHeaders()).filter(([k]) => !k.startsWith(':') && !DROP_HEADERS.has(k)));

    return async (patch = {}) => {
      const response = await ctx.request.post(url, { data: { ...body, ...patch }, headers, timeout: 120000 });
      const json = await response.json();
      if (String(json.code) !== '200') throw new Error(`${action}: LegacyHR ตอบ code ${json.code}`);
      return json;
    };
  } finally {
    await page.close().catch(() => {});
  }
}

const search = (page) => page.locator('a, button').filter({ hasText: /ค้นหา/ }).first().click({ timeout: 25000 });

module.exports = { connect, search };
