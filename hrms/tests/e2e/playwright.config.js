// ทดสอบผ่านเบราว์เซอร์จริง:  cd tests/e2e && npm install && npm test
// ใช้ฐานข้อมูลทดลองแยก (database/e2e.sqlite สร้างใหม่ทุกรอบจากข้อมูลตัวอย่าง DemoSeeder) — ไม่แตะฐานข้อมูลอื่น
const { defineConfig } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { root, port, env, artisan } = require('./artisan');

if (! process.env.TEST_WORKER_INDEX) {
    const seed = path.join(root, 'database/e2e-seed.sqlite');
    if (! fs.existsSync(seed)) { // ครั้งแรกใช้เวลาราว 2 นาที (ลบไฟล์นี้เมื่ออยากสร้างข้อมูลตัวอย่างใหม่)
        fs.writeFileSync(seed, '');
        artisan(['migrate', '--seed', '--force'], { DB_DATABASE: seed });
        artisan(['db:seed', '--class=DemoSeeder', '--force'], { DB_DATABASE: seed });
    }
    fs.copyFileSync(seed, env.DB_DATABASE);
    artisan(['migrate', '--force']);
}

module.exports = defineConfig({
    testDir: __dirname,
    workers: 1, // ทุกเทสต์ใช้ฐานข้อมูลเดียวกัน
    use: { baseURL: `http://localhost:${port}`, locale: 'th-TH', timezoneId: 'Asia/Bangkok', trace: 'retain-on-failure' },
    webServer: {
        // server.php ใช้ getcwd() เป็นโฟลเดอร์ public (เหมือน deploy/demo-serve.cmd)
        command: `php -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        cwd: path.join(root, 'public'), env, url: `http://localhost:${port}/up`, reuseExistingServer: false,
    },
});
