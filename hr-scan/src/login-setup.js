// One-time login setup (uses persistent profile dir for max session durability)
// รัน: npm run login
// เปิด Chromium headed → คุณ login เอง → กด Enter ใน terminal → profile ถูกเก็บถาวร

const path = require('path');
const readline = require('readline');
require('dotenv').config({ path: path.join(__dirname, '..', '.env') });
const { openContext, PROFILE_DIR } = require('./browser');

const HMS_BASE = process.env.HMS_BASE || 'https://acme.legacyhr.example';

(async () => {
  console.log('🔐 เปิด browser ให้คุณ login legacyhr...');
  console.log(`   Profile dir: ${PROFILE_DIR}`);
  const ctx = await openContext({ headless: false });
  const page = ctx.pages()[0] || await ctx.newPage();
  await page.goto(`${HMS_BASE}/auth/login`);

  console.log('\n👉 กรุณา login ในหน้าต่าง browser ที่เปิดขึ้น');
  console.log('   หลังเข้าหน้าหลักได้แล้ว → กด ENTER ที่ terminal นี้\n');

  const rl = readline.createInterface({ input: process.stdin, output: process.stdout });
  await new Promise(r => rl.question('กด Enter เมื่อ login เสร็จ: ', () => { rl.close(); r(); }));

  // verify by navigating to /welcome
  await page.goto(`${HMS_BASE}/welcome`, { waitUntil: 'networkidle' });
  await page.waitForTimeout(1500);
  const passwordField = await page.locator('input[type=password]').count();
  const hasLoginModal = await page.locator('#login-form-wrapper').count();
  if (passwordField > 0 || hasLoginModal > 0 || page.url().includes('/auth/login')) {
    console.log('⚠️  ยังเห็น login form — login อาจไม่สำเร็จ ลองใหม่ค่ะ');
  } else {
    console.log('✅ เก็บ session เรียบร้อย (persistent profile) — พรุ่งนี้รัน npm start ได้เลย');
    console.log('   session แบบนี้ทนนานกว่าเดิมเพราะรวม sessionStorage + IndexedDB ด้วย');
  }
  await ctx.close();
})().catch(e => { console.error('❌', e); process.exit(1); });
