// Shared browser context — persistent profile dir
// ใช้ launchPersistentContext แทน storageState เพราะ:
//  - เก็บ cookies + localStorage + sessionStorage + IndexedDB ครบ
//  - หลาย SPA (รวม legacyhr) ใช้ sessionStorage สำหรับ JWT token
//  - ทำให้ session ทนนานขึ้น (login 1 ครั้ง อยู่ยาว)

const { chromium } = require('playwright');
const path = require('path');
const fs = require('fs');

const PROFILE_DIR = path.join(__dirname, '..', '.profile');

async function openContext({ headless = true, viewport = { width: 1536, height: 800 } } = {}) {
  fs.mkdirSync(PROFILE_DIR, { recursive: true });
  const ctx = await chromium.launchPersistentContext(PROFILE_DIR, {
    headless,
    viewport,
    acceptDownloads: true,
    args: headless ? ['--disable-blink-features=AutomationControlled'] : [],
  });
  // ใน persistent context, ctx.pages()[0] คือ tab default
  return ctx;
}

function profileExists() {
  return fs.existsSync(PROFILE_DIR) && fs.readdirSync(PROFILE_DIR).length > 0;
}

module.exports = { openContext, profileExists, PROFILE_DIR };
