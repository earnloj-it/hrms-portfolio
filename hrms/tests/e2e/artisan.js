// รัน artisan บนฐานข้อมูลทดลองของ e2e (database/e2e.sqlite) — ค่าเดียวกับที่ server ของ Playwright ใช้
const { execFileSync } = require('child_process');
const path = require('path');

const root = path.resolve(__dirname, '../..');
const port = 8769;
const env = {
    ...process.env,
    PHP_INI_SCAN_DIR: process.env.PHP_INI_SCAN_DIR ?? 'C:\\Users\\user\\.acmehrms-php', // เครื่อง dev: php.ini ที่เปิด intl (เหมือน deploy/*.cmd)
    APP_ENV: 'local', APP_URL: `http://localhost:${port}`, DEMO_AUTOLOGIN: '1',
    DB_CONNECTION: 'sqlite', DB_DATABASE: path.join(root, 'database/e2e.sqlite'),
    SESSION_DRIVER: 'file', CACHE_STORE: 'file', LIFF_ID: 'local-preview', LINE_LOGIN_CHANNEL_ID: 'local-preview',
};
const artisan = (args, extra = {}) => execFileSync('php', ['artisan', ...args], { cwd: root, env: { ...env, ...extra }, encoding: 'utf8' });

module.exports = { root, port, env, artisan };
