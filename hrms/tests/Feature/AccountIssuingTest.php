<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Models\Employee;
use App\Models\User;
use App\Services\AccountIssuer;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AccountIssuingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['hr.employee_web_accounts' => true]); // ค่าเริ่มต้นปิดแล้ว — ชุดนี้ทดสอบกลไกที่ยังเก็บไว้
    }

    public function test_employee_web_accounts_are_off_by_default(): void
    {
        config(['hr.employee_web_accounts' => false]);
        $employee = Employee::create(['employee_code' => '65005', 'first_name' => 'สมชาย']);
        $this->artisan('hr:issue-accounts')->assertFailed();
        $this->assertSame(0, User::count());

        // ปุ่มออกบัญชีอยู่ที่หน้าข้อมูลพนักงาน และขึ้นเฉพาะเมื่อเปิดสวิตช์
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin)->get("/admin/employees/{$employee->id}/edit")->assertOk()->assertDontSee('ออกบัญชี');
        config(['hr.employee_web_accounts' => true]);
        $this->get("/admin/employees/{$employee->id}/edit")->assertOk()->assertSee('ออกบัญชี');
    }

    public function test_issue_creates_employee_account_once(): void
    {
        $employee = Employee::create(['employee_code' => '65005', 'prefix' => 'นาย', 'first_name' => 'สมชาย', 'last_name' => 'ใจดี']);

        $result = app(AccountIssuer::class)->issue($employee);

        $user = $result['user'];
        $this->assertSame('65005@hr.example.com', $user->email);
        $this->assertSame('65005', $user->login_name);
        $this->assertSame('นายสมชาย ใจดี', $user->name);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->hasRole('employee'));
        $this->assertTrue(Hash::check($result['password'], $user->password));
        $this->assertMatchesRegularExpression('/^[a-hj-km-np-z2-9]{8}$/', $result['password']);

        $this->assertNull(app(AccountIssuer::class)->issue($employee->fresh())); // มีแล้วไม่ออกซ้ำ
        $this->assertSame(1, User::count());
    }

    public function test_command_issues_for_active_only_and_writes_csv_without_printing_passwords(): void
    {
        Employee::create(['employee_code' => '1001', 'first_name' => 'หนึ่ง']);
        Employee::create(['employee_code' => '1002', 'first_name' => 'สอง', 'status' => 'probation']);
        Employee::create(['employee_code' => '1003', 'first_name' => 'ลาออก', 'status' => 'resigned']);

        $this->artisan('hr:issue-accounts')->assertSuccessful();

        $this->assertSame(2, User::count());
        $this->assertFalse(User::where('email', '1003@hr.example.com')->exists());

        $files = glob(storage_path('app/private/initial-passwords-*.csv'));
        $this->assertNotEmpty($files);
        $csv = file_get_contents(end($files));
        $this->assertStringContainsString('1001', $csv);
        $this->assertSame(3, substr_count(trim($csv), "\n") + 1); // header + 2 คน
        array_map('unlink', $files);

        $this->artisan('hr:issue-accounts')->expectsOutputToContain('ไม่มีพนักงานที่ต้องออกบัญชี');
    }

    public function test_login_with_employee_code_then_forced_to_change_password(): void
    {
        $employee = Employee::create(['employee_code' => '65005', 'first_name' => 'สมชาย']);
        $password = app(AccountIssuer::class)->issue($employee)['password'];

        Livewire::test(Login::class)
            ->fillForm(['email' => '65005', 'password' => 'wrong-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        Livewire::test(Login::class)
            ->fillForm(['email' => ' 65005 ', 'password' => $password])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticated();
        $this->get('/admin')->assertRedirect('/admin/profile');
    }

    public function test_email_login_still_works_and_reset_gives_new_temporary_password(): void
    {
        $admin = User::factory()->create(['email' => 'it@example.com', 'password' => 'Secret-12345']);
        $admin->assignRole('super_admin');

        Livewire::test(Login::class)->fillForm(['email' => 'IT@example.com', 'password' => 'Secret-12345'])->call('authenticate')->assertHasNoFormErrors();

        $staff = app(AccountIssuer::class)->issue(Employee::create(['employee_code' => '2001', 'first_name' => 'ลืมรหัส']))['user'];
        $staff->update(['must_change_password' => false]);

        $new = app(AccountIssuer::class)->reset($staff);

        $this->assertTrue(Hash::check($new, $staff->fresh()->password));
        $this->assertTrue($staff->fresh()->must_change_password);

        $this->actingAs($admin);
        $this->get('/admin/access/users')->assertOk();
        $this->get('/admin/employees')->assertOk();
    }
}
