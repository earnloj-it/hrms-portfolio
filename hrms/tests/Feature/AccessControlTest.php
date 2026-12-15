<?php

namespace Tests\Feature;

use App\Filament\Clusters\Access;
use App\Filament\Clusters\Rules;
use App\Filament\Clusters\Scanners;
use App\Filament\Pages\PendingWork;
use App\Filament\Resources\AttendancePunches\AttendancePunchResource;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private Department $engineering;

    private Department $accounting;

    private Site $siteA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->engineering = Department::create(['code' => 'D001', 'name' => 'วิศวกรรม']);
        $this->accounting = Department::create(['code' => 'D002', 'name' => 'บัญชี']);
        $this->siteA = Site::create(['code' => 'S01', 'name' => 'ไซต์ A']);
    }

    private function employee(string $code, array $attributes = []): Employee
    {
        return Employee::create(['employee_code' => $code, 'first_name' => "พนักงาน{$code}"] + $attributes);
    }

    private function userFor(?Employee $employee, string $role): User
    {
        $user = User::factory()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_employee_role_sees_only_self(): void
    {
        $me = $this->employee('1001', ['department_id' => $this->engineering->id]);
        $this->employee('1002', ['department_id' => $this->engineering->id]);

        $visible = Employee::visibleTo($this->userFor($me, 'employee'))->pluck('employee_code')->all();

        $this->assertSame(['1001'], $visible);
    }

    public function test_manager_sees_self_and_all_levels_of_subordinates(): void
    {
        $boss = $this->employee('2001');
        $lead = $this->employee('2002', ['manager_id' => $boss->id]);
        $this->employee('2003', ['manager_id' => $lead->id]);
        $this->employee('2999'); // คนนอกสายบังคับบัญชา

        $visible = Employee::visibleTo($this->userFor($boss, 'manager'))->orderBy('employee_code')->pluck('employee_code')->all();

        $this->assertSame(['2001', '2002', '2003'], $visible);
    }

    public function test_extra_user_scope_grants_other_site(): void
    {
        $me = $this->employee('3001');
        $this->employee('3002', ['site_id' => $this->siteA->id]);
        $this->employee('3003', ['department_id' => $this->accounting->id]);

        $user = $this->userFor($me, 'employee');
        $user->scopes()->create(['scope_type' => 'site', 'scope_id' => $this->siteA->id]);

        $visible = Employee::visibleTo($user->fresh())->orderBy('employee_code')->pluck('employee_code')->all();

        $this->assertSame(['3001', '3002'], $visible);
    }

    public function test_hr_sees_everyone_and_user_without_employee_sees_nobody(): void
    {
        $this->employee('4001');
        $this->employee('4002');

        $this->assertSame(2, Employee::visibleTo($this->userFor(null, 'hr'))->count());
        $this->assertSame(0, Employee::visibleTo($this->userFor(null, 'employee'))->count());
    }

    public function test_policies_follow_permissions_and_scope(): void
    {
        $me = $this->employee('5001');
        $other = $this->employee('5002');
        $staff = $this->userFor($me, 'employee');
        $hr = $this->userFor(null, 'hr');
        $admin = $this->userFor(null, 'super_admin');

        $this->assertTrue($staff->can('view', $me));
        $this->assertFalse($staff->can('view', $other));
        $this->assertFalse($staff->can('update', $me));
        $this->assertTrue($hr->can('update', $other));
        $this->assertFalse($hr->can('viewAny', Role::class));
        $this->assertFalse($hr->can('update', $admin));   // HR แตะบัญชี super_admin ไม่ได้

        // HR มอบได้เฉพาะ role ที่ตัวเองมีสิทธิ์ครบ: ไม่เพิ่มสิทธิ์เงินเดือนให้ตัวเอง/ใคร และไม่แก้บัญชีฝ่ายบัญชี (กันยึดบัญชี)
        $grantable = fn (User $user) => Role::all()->filter(fn (Role $role) => $user->canGrant($role))->pluck('name')->sort()->values()->all();
        $this->assertSame(['employee', 'hr', 'manager'], $grantable($hr));   // executive มีสิทธิ์ที่ HR ไม่มี → IT เป็นคนมอบ
        $this->assertCount(8, $grantable($admin));
        $this->assertFalse($hr->can('update', $this->userFor(null, 'payroll')));
        $this->assertTrue($hr->can('update', $hr));
        $this->actingAs($hr);
        Livewire::test(EditUser::class, ['record' => $hr->id])
            ->fillForm(['roles' => [Role::findByName('hr')->id, Role::findByName('payroll')->id]])->call('save')->assertHasErrors('data.roles.1');
        $this->assertFalse($hr->fresh()->can('salary.view'));
        $this->assertTrue($admin->can('delete', $other));
    }

    public function test_roles_of_the_dashboard_design_split_view_edit_and_settings(): void
    {
        $can = fn (string $role, string $permission) => Role::findByName($role)->hasPermissionTo($permission);

        // HR Officer: งานค้าง + แก้ข้อมูลรายคน + รายการหัก — ไม่เห็นเงินเดือน ไม่แตะการตั้งค่า/ผู้ใช้
        foreach (['leave.manage', 'employee.update', 'warning.create', 'deduction.manage', 'period.manage'] as $permission) {
            $this->assertTrue($can('hr_officer', $permission), $permission);
        }
        foreach (['salary.view', 'rule.view', 'shift.view', 'holiday.update', 'department.update', 'user.view', 'device.view', 'employee.delete'] as $permission) {
            $this->assertFalse($can('hr_officer', $permission), $permission);
        }
        // HR Manager: เพิ่มการตั้งค่านโยบาย + จุดลงเวลา GPS (ผู้ใช้กำหนด 14 ธ.ค. 2569) — เครื่องสแกน/ผู้ใช้/สิทธิ์ ยังเป็นของ IT
        foreach (['rule.manage', 'shift.update', 'holiday.create', 'leave_type.update', 'department.create', 'employee.delete', 'checkin_location.create'] as $permission) {
            $this->assertTrue($can('hr_manager', $permission), $permission);
        }
        foreach (['salary.view', 'user.view', 'role.view', 'device.view'] as $permission) {
            $this->assertFalse($can('hr_manager', $permission), $permission);
        }
        $this->assertSame(['executive.view'], Role::findByName('executive')->permissions->pluck('name')->all());

        // เมนู: HR Officer ไม่เห็นกลุ่มตั้งค่า; ผู้บริหารเข้าหน้าฝ่ายบุคคลไม่ได้
        $this->actingAs($this->userFor(null, 'hr_officer'));
        $this->get('/admin')->assertOk()->assertSee('งานค้าง')->assertSee('ข้อมูลพนักงาน (แก้ไข)')->assertSee('รายการหักและเงินกู้')
            ->assertDontSee('กฎบริษัทและการลา')->assertDontSee('ผู้ใช้และสิทธิ์')->assertDontSee('วันหยุดประจำปี')->assertDontSee('ทำเงินเดือน');
        $this->get('/admin/payroll')->assertForbidden();
        $this->get('/admin/rules/company-rules')->assertForbidden();
        // (เมนูถูกสร้างครั้งเดียวต่อ 1 test จึงตรวจบทบาทอื่นจากสิทธิ์ของเมนูโดยตรง)
        $this->actingAs($this->userFor(null, 'hr_manager'));
        $this->assertSame([true, false, true], [Rules::canAccessClusteredComponents(), Access::canAccessClusteredComponents(), Scanners::canAccessClusteredComponents()]);
        $this->actingAs($this->userFor(null, 'executive'));
        $this->assertFalse(PendingWork::canAccess());
        $this->get('/admin/pending-work')->assertForbidden();
        $this->get('/admin/employees')->assertForbidden();
    }

    public function test_reseeding_adds_only_new_permissions_to_existing_roles(): void
    {
        $hr = Role::findByName('hr');
        $hr->revokePermissionTo('employee.delete');                 // HR ปรับสิทธิ์เองในระบบ
        Permission::findByName('shift.view')->delete(); // จำลอง "โมดูลใหม่ยังไม่เคยมี"

        $this->seed(RolePermissionSeeder::class);

        $hr = Role::findByName('hr')->fresh();
        $this->assertTrue($hr->hasPermissionTo('shift.view'));      // สิทธิ์ใหม่ถูกเติมตามค่าตั้งต้น
        $this->assertFalse($hr->hasPermissionTo('employee.delete')); // ของที่ปรับเองไม่ถูกทับ
    }

    public function test_punches_and_days_are_limited_to_data_scope(): void
    {
        $me = $this->employee('8001', ['scan_pin' => '8001']);
        $this->employee('8002', ['scan_pin' => '8002']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '8001', 'punched_at' => '2026-09-16 08:00:00']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '8002', 'punched_at' => '2026-09-16 08:01:00']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '9999', 'punched_at' => '2026-09-16 08:02:00']);

        $this->actingAs($this->userFor($me, 'employee'));
        $this->assertSame(['8001'], AttendancePunchResource::getEloquentQuery()->pluck('pin')->all());

        $this->actingAs($this->userFor(null, 'hr'));
        $this->assertSame(3, AttendancePunchResource::getEloquentQuery()->count());
    }

    public function test_national_id_is_encrypted_at_rest(): void
    {
        $employee = $this->employee('6001', ['national_id' => '1234567890123']);

        $this->assertSame('1234567890123', $employee->fresh()->national_id);
        $this->assertNotSame('1234567890123', \DB::table('employees')->where('id', $employee->id)->value('national_id'));
    }

    public function test_panel_pages_render_for_admin_and_hide_from_staff(): void
    {
        $admin = $this->userFor(null, 'super_admin');
        $staff = $this->userFor($this->employee('7001'), 'employee');

        foreach (['employees', 'employees/create', 'organization/departments', 'organization/positions', 'organization/sites', 'scanners/devices', 'access/users', 'access/users/create', 'access/roles', 'access/roles/create',
            'shifts', 'shifts/create', 'leave-calendar', 'attendance-punches', 'daily-time/attendance-days'] as $page) {
            $this->actingAs($admin)->get("/admin/{$page}")->assertOk();
        }

        $this->actingAs($staff)->get('/admin/employees')->assertOk();
        $this->actingAs($staff)->get('/admin/access/users')->assertForbidden();
        $this->actingAs($staff)->get('/admin/access/roles')->assertForbidden();
        $this->actingAs($staff)->get('/admin/scanners/devices')->assertForbidden();
        $this->actingAs($staff)->get('/admin/daily-time/attendance-days')->assertOk();
        $this->actingAs($staff)->get('/admin/shifts')->assertForbidden();
    }

    public function test_must_change_password_redirects_to_profile(): void
    {
        $user = $this->userFor(null, 'hr');
        $user->update(['must_change_password' => true]);

        $this->actingAs($user)->get('/admin/employees')->assertRedirect('/admin/profile');
        $this->actingAs($user)->get('/admin/profile')->assertOk();
    }

    public function test_inactive_user_cannot_access_panel(): void
    {
        $user = $this->userFor(null, 'hr');
        $user->update(['is_active' => false]);

        $this->actingAs($user)->get('/admin/employees')->assertForbidden();
    }

    public function test_create_admin_command_writes_password_to_file_only(): void
    {
        $this->artisan('hr:create-admin', ['email' => 'it@example.test'])
            ->doesntExpectOutputToContain('password:')
            ->assertSuccessful();

        $admin = User::where('email', 'it@example.test')->first();
        $this->assertTrue($admin->hasRole('super_admin'));
        $this->assertTrue($admin->must_change_password);
        $this->assertFileExists(storage_path('app/private/first-admin-password.txt'));
        @unlink(storage_path('app/private/first-admin-password.txt'));
    }
}
