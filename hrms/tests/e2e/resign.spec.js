// ขั้นตอนลาออก ตั้งแต่ HR ตั้ง "พ้นสภาพ" บนเว็บ จนถึงงานพ้นสภาพรายคืน (App\Services\Offboarding)
// คนลาออก = 65005 สมชาย (มีบัญชีเว็บ staff@example.test + ผูก LINE) · ลูกน้อง = 65012 · หัวหน้าชั้นถัดไป = 70011
const { test, expect } = require('@playwright/test');
const { artisan } = require('./artisan');

const php = (code) => artisan(['tinker', '--execute', code]).trim();
const deleteCommands = () => Number(php('echo App\\Models\\DeviceCommand::where("command", "DATA DELETE USERINFO PIN=65005")->count();'));

test.describe.configure({ mode: 'serial' });

let leaver, staff;

test.beforeAll(() => {
    [leaver, staff] = php(`
        $e = fn ($code) => App\\Models\\Employee::where('employee_code', $code)->firstOrFail();
        $e('65005')->update(['manager_id' => $e('70011')->id]);
        $e('65012')->update(['manager_id' => $e('65005')->id]);
        App\\Models\\LeaveRequest::create(['employee_id' => $e('65005')->id, 'leave_type_id' => App\\Models\\LeaveType::where('code', '06')->value('id'),
            'start_date' => today(), 'end_date' => today(), 'day_part' => 'full', 'days' => 1]);
        echo $e('65005')->id, ' ', $e('65012')->id;
    `).split(' ');
});

test('ก่อนลาออก: ใช้ LINE และเข้าเว็บได้', async ({ page }) => {
    await page.goto('/demo-liff/65005');
    await expect(page).not.toHaveURL(/\/liff\/link/);
    const response = await page.goto('/demo-login/staff@example.test');
    expect(response.status()).toBe(200);
});

test('HR ตั้งพ้นสภาพ + วันพ้นสภาพ = เมื่อวาน → ย้ายไปแท็บพ้นสภาพ', async ({ page }) => {
    await page.goto('/demo-login/demo@example.test');
    await page.goto(`/admin/employees/${leaver}`);
    await expect(page.getByText('LINE: ผูกแล้ว')).toBeVisible();

    await page.goto(`/admin/employees/${leaver}/edit`, { waitUntil: 'networkidle' });
    await page.getByRole('combobox', { name: 'สถานะ' }).selectOption('resigned');
    const yesterday = new Date(Date.now() - 86400000);
    await page.getByLabel('วันพ้นสภาพ', { exact: true }).click();
    const panel = page.locator('.fi-fo-date-time-picker-panel:visible');
    await panel.getByLabel('Year').fill(String(yesterday.getFullYear()));
    await panel.getByLabel('Month').selectOption(String(yesterday.getMonth()));
    await panel.getByRole('grid').getByText(String(yesterday.getDate()), { exact: true }).click();
    await page.getByRole('button', { name: 'บันทึก', exact: true }).click();
    await expect(page.getByText('บันทึกข้อมูลเรียบร้อย')).toBeVisible();

    await page.goto('/admin/employees');
    await expect(page.getByRole('link', { name: /65012/ })).toBeVisible();
    await expect(page.getByRole('link', { name: /65005/ })).toHaveCount(0);
    await page.goto('/admin/employees?status=resigned');
    await expect(page.getByRole('link', { name: /65005/ })).toBeVisible();
});

test('คนลาออกถูกตัดสิทธิ์ทันที: LINE ใช้ไม่ได้ เข้าเว็บไม่ได้', async ({ page }) => {
    await page.goto('/demo-liff/65005');
    await expect(page).toHaveURL(/\/liff\/link/);
    const response = await page.goto('/demo-login/staff@example.test');
    expect(response.status()).toBe(403);
});

test('งานพ้นสภาพรายคืน: ย้ายลูกน้อง ยกเลิกใบค้าง ตัด LINE ปิดบัญชีเว็บ สั่งลบจากเครื่องสแกน — ครั้งเดียว', async ({ page }) => {
    expect(deleteCommands()).toBe(0);
    artisan(['schedule:test', '--name=employees:offboard']);
    artisan(['schedule:test', '--name=employees:offboard']); // รันซ้ำต้องไม่ทำอีก
    expect(deleteCommands()).toBe(1); // ข้อมูลตัวอย่างมีเครื่องสแกนที่ใช้งานอยู่ 1 เครื่อง
    expect(php('echo (int) App\\Models\\User::where("email", "staff@example.test")->value("is_active");')).toBe('0');

    await page.goto('/demo-login/demo@example.test');
    await page.goto(`/admin/employees/${leaver}`);
    await expect(page.getByText('LINE: ยังไม่ผูกบัญชี')).toBeVisible();
    await page.goto(`/admin/employees/${leaver}/leave`);
    await page.getByText('Loading...').scrollIntoViewIfNeeded(); // ตารางใบลาโหลดเมื่อเลื่อนมาถึง
    await expect(page.getByRole('row', { name: /ลาพักร้อน.*ยกเลิก/ })).toBeVisible();
    await page.goto(`/admin/employees/${staff}/job`);
    await expect(page.getByText(/70011.*พิมพ์ชนก/)).toBeVisible();
});
