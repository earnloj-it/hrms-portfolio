// ข่าวสาร (ข้อกำหนด 11): HR ลงประกาศบนเว็บ → การ์ด LINE N31 เข้าคิว → พนักงานเห็นใน LIFF และกดรับทราบ → HR เห็นยอดรับทราบ
// HR = demo@example.test · พนักงาน = 65012
const { test, expect } = require('@playwright/test');
const { artisan } = require('./artisan');

const php = (code) => artisan(['tinker', '--execute', code]).trim();
const title = 'ประกาศทดสอบ วันหยุดปีใหม่';

test.describe.configure({ mode: 'serial' });

// เข้า LIFF แบบพนักงาน — ครั้งแรกต้องกดยินยอมประกาศความเป็นส่วนตัวก่อน
const liff = async (page) => {
    await page.goto('/demo-liff/65012');
    if (page.url().includes('/liff/consent')) {
        await page.getByRole('checkbox').check();
        await page.getByRole('button').click();
        await expect(page).not.toHaveURL(/consent/);
    }
};

test('HR ลงประกาศที่ต้องรับทราบ: ฉบับร่างพนักงานยังไม่เห็น', async ({ page }) => {
    await page.goto('/demo-login/demo@example.test');
    await page.goto('/admin/announcements/create', { waitUntil: 'networkidle' });
    await page.getByLabel('หัวข้อ').fill(title);
    await page.getByLabel('เนื้อหา').fill('บริษัทหยุดวันที่ 31 ธ.ค. ถึง 1 ม.ค.\nเปิดทำงานวันที่ 2 ม.ค.');
    await page.getByRole('switch', { name: 'ต้องกดรับทราบ' }).click();
    await page.locator('input[type=file]').setInputFiles({ name: 'memo.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n%%EOF\n') });
    await expect(page.locator('.filepond--file-status-main')).toContainText(/เสร็จ|complete/i, { timeout: 15000 });
    await page.getByRole('button', { name: 'บันทึก', exact: true }).click();
    await expect(page).toHaveURL(/\/admin\/announcements\/\d+\/edit/);

    await liff(page);
    await page.goto('/liff/news');
    await expect(page.getByText(title)).toHaveCount(0);
    expect(php('echo App\\Models\\Announcement::notify();')).toBe('0');
});

test('เผยแพร่ → การ์ด LINE N31 เข้าคิวคนละ 1 ใบ ครั้งเดียว', async ({ page }) => {
    await page.goto('/demo-login/demo@example.test');
    await page.goto('/admin/announcements');
    await page.getByRole('link', { name: title }).first().click();
    await page.waitForLoadState('networkidle');
    await page.getByLabel('เผยแพร่เมื่อ', { exact: true }).click();
    await page.locator('.fi-fo-date-time-picker-panel:visible').getByRole('grid').getByText(String(new Date().getDate()), { exact: true }).click();
    await page.getByRole('button', { name: 'บันทึก', exact: true }).click();
    await expect(page.getByText('บันทึกข้อมูลเรียบร้อย')).toBeVisible();

    const linked = Number(php('echo App\\Models\\Employee::whereNotNull("line_user_id")->where("status", "!=", "resigned")->count();'));
    expect(linked).toBeGreaterThan(0);
    expect(Number(php('echo App\\Models\\Announcement::notify();'))).toBe(linked);
    expect(php('echo App\\Models\\Announcement::notify();')).toBe('0');
    const card = JSON.parse(php('echo App\\Models\\HrNotification::where("code", "N31")->whereRelation("employee", "employee_code", "65012")->sole()->toJson();'));
    expect(card.title).toBe('HR · ประกาศใหม่');
    expect(card.body).toContain(title);
    expect(card.buttons[0].label).toBe('อ่านและรับทราบ');
});

test('พนักงาน: หน้าแรกขึ้นประกาศล่าสุด → เปิดอ่าน → กดรับทราบ', async ({ page }) => {
    await liff(page);
    await page.goto('/liff/home');
    const latest = page.locator('section.list a', { hasText: title });
    await expect(latest).toContainText('รอรับทราบ');

    await page.goto('/liff/news');
    await expect(page.locator('a', { hasText: title })).toContainText('รอรับทราบ');
    await page.locator('a', { hasText: title }).click();
    await expect(page.getByText('เปิดทำงานวันที่ 2 ม.ค.')).toBeVisible();
    // ไฟล์แนบ: ลิงก์มีลายเซ็น เปิดได้แม้ไม่มี session (เบราว์เซอร์นอก LINE)
    const file = await page.getByRole('link', { name: 'เปิดเอกสารแนบ (PDF)' }).getAttribute('href');
    const response = await (await page.context().browser().newContext()).request.get(file);
    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toContain('pdf');
    await page.getByRole('button', { name: 'รับทราบ' }).click();
    await expect(page.getByText(/คุณกดรับทราบแล้วเมื่อ/)).toBeVisible();

    await page.goto('/liff/news');
    await expect(page.locator('a', { hasText: title })).toContainText('รับทราบแล้ว');
});

test('ปุ่มบนการ์ด LINE พาไปหน้าประกาศนั้น', async ({ page }) => {
    const [card, news] = php('$c = App\\Models\\HrNotification::where("code", "N31")->whereRelation("employee", "employee_code", "65012")->sole(); echo $c->id, " ", $c->buttons[0]["path"];').split(' ');
    await liff(page);
    await page.goto(`/liff/n/${card}?b=0`);
    await expect(page).toHaveURL(new RegExp(`${news}$`));
    await expect(page.getByRole('heading', { name: title })).toBeVisible();
});

test('HR เห็นยอดรับทราบ 1 คน', async ({ page }) => {
    await page.goto('/demo-login/demo@example.test');
    await page.goto('/admin/announcements');
    await expect(page.getByRole('row', { name: new RegExp(title) })).toContainText(/1 \/ \d+ คน/);
});
