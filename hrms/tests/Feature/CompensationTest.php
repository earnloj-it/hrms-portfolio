<?php

namespace Tests\Feature;

use App\Filament\Pages\PayrollRun;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\RelationManagers\SalariesRelationManager;
use App\Models\Employee;
use App\Models\PayItem;
use App\Models\User;
use Database\Seeders\PayItemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CompensationTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, PayItemSeeder::class]);
        $this->employee = Employee::create(['employee_code' => '65005', 'first_name' => 'สมชาย']);
        $this->employee->salaries()->create(['effective_date' => '2026-01-01', 'base_salary' => 25000]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_pay_items_seeded_with_legacyhr_codes(): void
    {
        $this->assertSame('ค่าตำแหน่ง', PayItem::where('code', 'ST0001')->value('name'));
        $this->assertSame('deduction', PayItem::where('code', 'social_insurance')->value('side'));
        $this->assertGreaterThanOrEqual(40, PayItem::count());

        $this->seed(PayItemSeeder::class); // รันซ้ำไม่เพิ่ม
        $this->assertSame(1, PayItem::where('code', 'ST0001')->count());
    }

    public function test_salary_tab_is_hidden_from_general_hr_but_visible_to_payroll(): void
    {
        $page = EditEmployee::class;

        $this->actingAs($this->user('hr'));
        $this->assertFalse(SalariesRelationManager::canViewForRecord($this->employee, $page));
        $this->get("/admin/employees/{$this->employee->id}/edit")->assertOk()->assertDontSee('25,000');
        $this->get("/admin/employees/{$this->employee->id}/pay")->assertForbidden();
        $this->get('/admin/payroll')->assertForbidden();
        $this->get('/admin/payroll-deductions')->assertForbidden();
        $this->get('/admin/payslips/print?month=2026-09')->assertForbidden();

        $this->actingAs($this->user('payroll'));
        $this->assertTrue(SalariesRelationManager::canViewForRecord($this->employee, $page));
        Livewire::test(SalariesRelationManager::class, ['ownerRecord' => $this->employee, 'pageClass' => $page])
            ->assertOk()->assertSee('25,000.00');
        $this->get('/admin/pay-items')->assertOk();

        // หน้าเงินเดือนของพนักงาน: สลิปของเดือน + ยอดคงเหลือ; หน้าทำเงินเดือน; หน้าพิมพ์สลิปทุกคน
        $this->get("/admin/employees/{$this->employee->id}/pay?month=2026-09")->assertOk()
            ->assertSee('สลิปเงินเดือน')->assertSee('ฉบับร่าง')->assertSee('25,000.00')->assertSee('ประกันสังคม 5%')->assertSee('875.00')->assertSee('24,075.00')
            ->assertSee('รายการหักของคนนี้')->assertSee('กองทุนสงเคราะห์ลูกจ้าง')->assertSee('50.00')->assertSee('คืนค่าวัสดุ/ค่าบัตร')->assertSee('พิมพ์สลิปเดือนนี้');
        $this->get('/admin/payroll?month=2026-09')->assertOk()->assertSee('ทำเงินเดือน / สลิป')->assertSee('24,075.00')->assertSee('ร่าง');
        $this->get('/admin/payslips/print?month=2026-09')->assertOk()->assertSee('ใบจ่ายเงินเดือน')->assertSee('กันยายน 2569')->assertSee('24,075.00')->assertSee('ฉบับร่าง');
        $this->get("/admin/payslips/print?month=2026-09&employee={$this->employee->id}")->assertOk()->assertSee('1 ใบ');

        // ออกสลิป → นิ่ง; ยกเลิก → กลับเป็นร่าง
        Livewire::withQueryParams(['month' => '2026-09'])->test(PayrollRun::class)
            ->callAction('issue')->assertSee('ออกแล้ว')
            ->callAction('reopen')->assertDontSee('ออกแล้ว');

        $this->actingAs($this->user('employee'));
        $this->get('/admin/pay-items')->assertForbidden();
    }

    public function test_salary_amount_is_not_written_to_activity_log(): void
    {
        $this->employee->salaries()->create(['effective_date' => '2026-07-01', 'base_salary' => 31234.56]);

        $this->assertStringNotContainsString('31234', \DB::table('activity_log')->get()->toJson());
    }
}
