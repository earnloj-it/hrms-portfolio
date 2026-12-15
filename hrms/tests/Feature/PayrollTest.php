<?php

namespace Tests\Feature;

use App\Filament\Pages\PayrollDeductions;
use App\Filament\Resources\Employees\Pages\EmployeePay;
use App\Models\AttendanceCycleSummary;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDeduction;
use App\Models\EmployeePayItem;
use App\Models\EmployeeSalary;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\PayItem;
use App\Models\PayrollInput;
use App\Models\Payslip;
use App\Models\Shift;
use App\Models\User;
use App\Services\PayrollService;
use App\Support\Deductions;
use App\Support\HrRules;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\PayItemSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private Employee $staff;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 10:00:00');
        CarbonImmutable::setTestNow('2026-11-30 10:00:00');
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class, PayItemSeeder::class]);
        Shift::create(['code' => 'D', 'name' => 'ปกติ', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $department = Department::create(['code' => 'D003', 'name' => 'ต้นทุน', 'type' => 'office']);
        $this->staff = Employee::create(['employee_code' => '60001', 'scan_pin' => '60001', 'first_name' => 'สมชาย', 'department_id' => $department->id, 'start_date' => '2020-01-01']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');
    }

    private function salary(float $amount, ?Employee $employee = null, ?string $note = null): void
    {
        EmployeeSalary::create(['employee_id' => ($employee ?? $this->staff)->id, 'effective_date' => '2026-01-01', 'base_salary' => $amount, 'note' => $note]);
    }

    private function item(string $code, array $values): EmployeePayItem
    {
        return EmployeePayItem::create($values + ['employee_id' => $this->staff->id, 'pay_item_id' => PayItem::where('code', $code)->value('id'), 'amount' => 0, 'effective_date' => '2026-01-01']);
    }

    /** ติ๊ก/ตั้งค่ารายการหักของพนักงาน */
    private function tick(string $kind, bool $on = true, array $values = [], ?Employee $employee = null): void
    {
        EmployeeDeduction::updateOrCreate(['employee_id' => ($employee ?? $this->staff)->id, 'kind' => $kind], $values + ['enabled' => $on]);
    }

    private function input(string $kind, float $value, int $month = 11): void
    {
        PayrollInput::updateOrCreate(['employee_id' => $this->staff->id, 'year' => 2026, 'month' => $month, 'kind' => $kind], ['value' => $value]);
    }

    private function slip(int $month = 11, ?Employee $employee = null): array
    {
        return app(PayrollService::class)->slip(($employee ?? $this->staff)->fresh(['salaries', 'payItems.payItem', 'payslips', 'deductions', 'payrollInputs']), 2026, $month);
    }

    private function line(array $slip, string $code): ?float
    {
        return collect($slip['lines'])->firstWhere('code', $code)['amount'] ?? null;
    }

    public function test_default_salary_slip_has_the_default_deductions_only(): void
    {
        $this->assertSame(['ยังไม่มีอัตราเงินเดือน'], $this->slip()['warnings']);

        $this->artisan('hr:default-salary')->assertSuccessful();
        $this->artisan('hr:default-salary 20000')->assertSuccessful(); // คนที่มีอัตราแล้วไม่ถูกแตะ
        $slip = $this->slip();
        // ค่าเริ่มต้นของคนที่ยังไม่เคยตั้ง: ปกส. 5% + กองทุนสงเคราะห์ 50 บาท (+ ขาด-ลา-สาย และประกันผลงาน ซึ่งเดือนนี้ไม่มียอด)
        $this->assertSame([15000.0, 750.0, 50.0], [$this->line($slip, 'salary'), $this->line($slip, 'social_insurance'), $this->line($slip, 'welfare_fund')]);
        $this->assertSame([15000.0, 800.0, 14200.0], [$slip['income'], $slip['deduction'], $slip['net']]);
        $this->assertSame(['ใช้เงินเดือนเริ่มต้น ยังไม่ใช่ตัวเลขจริง'], $slip['warnings']);
        $this->assertSame(['social_insurance', 'welfare_fund'], collect($slip['lines'])->where('side', 'deduction')->pluck('code')->all());
    }

    public function test_social_security_ceiling_floor_untick_and_proration(): void
    {
        $this->salary(40000);
        $this->assertSame(875.0, $this->line($this->slip(), 'social_insurance'));          // เพดานฐาน 17,500

        app(HrRules::class)->save(['sso_wage_max' => 20000]);
        $this->assertSame(1000.0, $this->line($this->slip(), 'social_insurance'));

        // เอาติ๊กออก = ไม่หัก; กองทุนสงเคราะห์ปิดทั้งบริษัทได้ด้วยอัตรา 0
        $this->tick('sso', false);
        $this->assertNull($this->line($this->slip(), 'social_insurance'));
        $this->assertSame(50.0, $this->line($this->slip(), 'welfare_fund'));                // ยอดคงที่ ไม่ขึ้นกับเงินเดือน
        $this->tick('welfare', true, ['amount' => 80]);
        $this->assertSame(80.0, $this->line($this->slip(), 'welfare_fund'));                // ยอดรายคนทับยอดเริ่มต้น
        app(HrRules::class)->save(['welfare_fund_amount' => 0]);
        $this->assertSame(80.0, $this->line($this->slip(), 'welfare_fund'));
        $this->tick('welfare', true, ['amount' => null]);
        $this->assertNull($this->line($this->slip(), 'welfare_fund'));

        // เข้างานวันที่ 16 พ.ย. = 15 วัน → 40,000 ÷ 30 × 15
        $this->tick('sso');
        $this->staff->update(['start_date' => '2026-11-16']);
        $slip = $this->slip();
        $this->assertSame([20000.0, 15], [$this->line($slip, 'salary'), $slip['info']['work_days']]);

        // ค่าจ้างต่ำกว่าฐานต่ำสุด: คิดจาก 1,650
        $low = Employee::create(['employee_code' => '60002', 'first_name' => 'น้อย', 'start_date' => '2020-01-01']);
        $this->salary(1000, $low);
        $this->assertSame(83.0, $this->line($this->slip(11, $low), 'social_insurance'));    // 82.5 ปัดขึ้น
    }

    public function test_absence_late_leave_ot_and_guarantee(): void
    {
        $this->salary(30000);
        // สายรอบ พ.ย. 90 นาที (อนุโลม 30) → 60 นาที × 30000÷30÷8÷60 = 125
        AttendanceCycleSummary::create(['employee_id' => $this->staff->id, 'year' => 2026, 'month' => 11, 'from_date' => '2026-10-26', 'to_date' => '2026-11-25', 'late_count' => 3, 'late_minutes' => 90]);
        // ลาไม่รับค่าจ้าง 2 วันในรอบ (27 ต.ค.) + 1 วันนอกรอบ (27 พ.ย.)
        $unpaid = LeaveType::where('is_paid', false)->value('id');
        foreach (['2026-10-27' => 2, '2026-11-27' => 1] as $date => $days) {
            LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $unpaid, 'start_date' => $date, 'end_date' => $date, 'day_part' => 'full', 'days' => $days])->forceFill(['status' => 'approved'])->saveQuietly();
        }
        // OT 4 ชม. x1.5 → ฐาน 30,000 ÷ 30 ÷ 8 = 125/ชม. × 6 = 750
        OtRequest::create(['employee_id' => $this->staff->id, 'work_date' => '2026-11-10', 'start_time' => '17:00', 'end_time' => '21:00', 'rate' => 1.5, 'requested_minutes' => 240])->forceFill(['status' => 'approved', 'actual_minutes' => 240])->saveQuietly();

        $slip = $this->slip();
        $this->assertSame([125.0, 2000.0, null, 750.0, 37.5], [$this->line($slip, 'late'), $this->line($slip, 'unpaid_leave'), $this->line($slip, 'absent'), $this->line($slip, 'ot'), $this->line($slip, 'work_insurance')]);
        // ปกส. จากค่าจ้างที่จ่ายจริง 30000 − 125 − 2000 = 27,875 → เพดาน 17,500; กองทุนสงเคราะห์ 50 บาทคงที่
        $this->assertSame([875.0, 50.0, 30750.0, 3087.5, 27662.5], [$this->line($slip, 'social_insurance'), $this->line($slip, 'welfare_fund'), $slip['income'], $slip['deduction'], $slip['net']]);

        // HR คีย์ขาดงาน 1.5 วันของเดือน → × 1,000/วัน; สลิปพิมพ์รวมเป็นบรรทัด "ขาด-ลา-มาสาย" และ "คืนเงินยืม/ประกัน"
        $this->input('absence', 1.5);
        $slip = $this->slip();
        $this->assertSame([1500.0, 1.5], [$this->line($slip, 'absent'), $slip['info']['absent_days']]);
        $shown = collect(Deductions::display($slip['lines']))->keyBy('name');
        $this->assertSame(3625.0, $shown['ขาด-ลา-มาสาย']['amount']);
        $this->assertStringContainsString('ขาดงาน 1,500.00 (1.5 วัน)', $shown['ขาด-ลา-มาสาย']['note']);
        $this->assertSame(37.5, $shown['คืนเงินยืม/ประกัน']['amount']);
        $this->assertSame([3625.0, 37.5], [Deductions::byGroup($slip['lines'])['absence'], Deductions::byGroup($slip['lines'])['loan']]);

        // เอาติ๊กขาด-ลา-มาสายออก = ไม่หักทั้งสาย ลา ขาด (และฐาน ปกส. ไม่ถูกลด)
        $this->tick('absence', false);
        $slip = $this->slip();
        $this->assertSame([null, null, null, 50.0], [$this->line($slip, 'late'), $this->line($slip, 'unpaid_leave'), $this->line($slip, 'absent'), $this->line($slip, 'welfare_fund')]);

        // ประกันผลงาน: ใส่ยอดประจำ → ใช้ยอดนั้นแทน % ของ OT; เอาติ๊กออก / ตั้งกฎ 0% = ไม่หัก
        $this->tick('guarantee', true, ['amount' => 200]);
        $this->assertSame(200.0, $this->line($this->slip(), 'work_insurance'));
        $this->tick('guarantee', false);
        $this->assertNull($this->line($this->slip(), 'work_insurance'));
        $this->tick('guarantee', true, ['amount' => null]);
        app(HrRules::class)->save(['guarantee_ot_percent' => 0]);
        $this->assertNull($this->line($this->slip(), 'work_insurance'));
    }

    public function test_tax_and_monthly_deductions_follow_the_ticks(): void
    {
        $this->salary(20000);
        $this->item('ST0001', ['amount' => 2000]);                                          // ค่าตำแหน่ง
        foreach (['sso', 'welfare', 'guarantee'] as $kind) {
            $this->tick($kind, false);
        }

        // ยังไม่ติ๊ก = คีย์ยอดไว้ก็ไม่หัก
        $this->input('electric', 350);
        $this->input('material', 120);
        $this->input('other', 99);
        $this->assertSame([], collect($this->slip()['lines'])->where('side', 'deduction')->all());

        $this->tick('electric');
        $this->tick('other', true, ['note' => 'ค่าชุดพนักงาน']);
        $this->tick('tax');                                                                 // ค่าเริ่มต้น ภงด.3 = 3% ของรายรับ 22,000
        $slip = $this->slip();
        $this->assertSame([660.0, 350.0, null, 99.0], [$this->line($slip, 'tax'), $this->line($slip, 'electric'), $this->line($slip, 'material'), $this->line($slip, 'other')]);
        $this->assertSame(['ภงด.3 หัก ณ ที่จ่าย', 'ค่าไฟ', 'อื่นๆ · ค่าชุดพนักงาน'], collect(Deductions::display($slip['lines']))->pluck('name')->all());
        $this->assertNull($this->line($this->slip(12), 'electric'));                        // ตัวเลขรายเดือนเป็นของเดือนนั้นเท่านั้น

        $this->tick('tax', true, ['mode' => 'pnd1', 'amount' => 450]);
        $slip = $this->slip();
        $this->assertSame([450.0, 'ภงด.1 ภาษีเงินได้'], [$this->line($slip, 'tax'), collect($slip['lines'])->firstWhere('code', 'tax')['name']]);
    }

    public function test_balances_decrease_only_when_slips_are_issued(): void
    {
        $this->salary(20000);
        foreach (['sso', 'welfare', 'guarantee'] as $kind) {
            $this->tick($kind, false);
        }
        $this->item('ST0001', ['amount' => 2000]);                                              // ค่าตำแหน่ง
        $this->tick('loan', true, ['amount' => 1500, 'principal' => 4000, 'opening_paid' => 1000]);  // เงินยืม เหลือ 3,000
        $this->tick('slf', true, ['amount' => 500]);                                             // กยศ. ไม่มียอดรวม
        $service = app(PayrollService::class);

        $slip = $this->slip(10);
        $this->assertSame([2000.0, 1500.0, 500.0, 22000.0], [$this->line($slip, 'ST0001'), $this->line($slip, 'loan'), $this->line($slip, 'slf'), $slip['income']]);
        $balance = fn (string $kind = 'loan') => $service->balances($this->staff->fresh(['deductions', 'payslips']))[$kind];
        $this->assertSame([1000.0, 3000.0], [$balance()['paid'], $balance()['remaining']]);              // ร่าง ยังไม่นับ

        $this->assertSame(1, $service->issue($this->admin, 2026, 10));
        $this->assertSame(0, $service->issue($this->admin, 2026, 10));                                   // ออกซ้ำไม่ได้
        $this->assertSame([2500.0, 1500.0], [$balance()['paid'], $balance()['remaining']]);
        $this->assertSame([500.0, null], [$balance('slf')['paid'], $balance('slf')['remaining']]);
        $this->assertSame('issued', $this->slip(10)['status']);

        // สลิปที่ออกแล้วนิ่ง แม้แก้เงินเดือนทีหลัง; เดือนถัดไปหักได้แค่ยอดที่เหลือ
        EmployeeSalary::where('employee_id', $this->staff->id)->update(['base_salary' => 99999]);
        $this->assertSame(20000.0, $this->line($this->slip(10), 'salary'));
        $service->issue($this->admin, 2026, 11);
        $this->assertSame([1500.0, 0.0], [$this->line($this->slip(11), 'loan'), $balance()['remaining']]);
        $this->assertNull($this->line($this->slip(12), 'loan'));                                         // ครบยอดแล้ว ไม่หักต่อ
        $this->assertSame(500.0, $this->line($this->slip(12), 'slf'));

        // ยกเลิกการออก → ยอดกลับ
        $this->assertSame(1, $service->reopen($this->admin, 2026, 11));
        $this->assertSame(1500.0, $balance()['remaining']);
        $this->assertSame(1, Payslip::count());
    }

    public function test_deduction_grid_and_employee_tab_save_ticks_and_amounts(): void
    {
        $this->salary(20000);
        $other = Employee::create(['employee_code' => '60002', 'first_name' => 'สมหญิง', 'start_date' => '2020-01-01']);
        $this->actingAs($this->admin);
        $id = $this->staff->id;
        $state = fn (?Employee $employee = null) => Deductions::state(($employee ?? $this->staff)->fresh('deductions'));

        $this->get('/admin/payroll-deductions?month=2026-11')->assertOk()->assertSee('รายการหักรายคน')
            ->assertSee('สมชาย')->assertSee('สมหญิง')->assertSee('คืนค่าวัสดุ/ค่าบัตร')->assertSee('กองทุนสงเคราะห์ลูกจ้าง')->assertSee('คืนเงินยืม')->assertSee('ประกันผลงาน')->assertSee('อื่นๆ');

        $grid = Livewire::withQueryParams(['month' => '2026-11', 'edit' => 1])->test(PayrollDeductions::class)
            ->call('tickDeduction', $id, 'electric', true)
            ->call('setPayrollInput', $id, 'electric', '350.50')
            ->call('tickDeduction', $id, 'sso', false)
            ->call('tickDeduction', $id, 'tax', true)
            ->call('setDeduction', $id, 'tax', 'mode', 'pnd1')
            ->call('setDeduction', $id, 'tax', 'amount', '1,200')
            ->call('setDeduction', $id, 'loan', 'amount', '500');
        $this->assertSame([true, false, 'pnd1', 1200.0, 500.0, false], [$state()['electric']['enabled'], $state()['sso']['enabled'], $state()['tax']['mode'], $state()['tax']['amount'], $state()['loan']['amount'], $state()['loan']['enabled']]);
        $slip = $this->slip();
        $this->assertSame([350.5, 1200.0, null, null], [$this->line($slip, 'electric'), $this->line($slip, 'tax'), $this->line($slip, 'social_insurance'), $this->line($slip, 'loan')]);

        // ทั้งคอลัมน์ + คัดลอกยอดรายเดือนจากเดือนก่อน (เฉพาะช่องที่ยังว่าง)
        $grid->call('tickAll', 'electric', true)->call('tickAll', 'welfare', false);
        $this->assertSame([true, false], [$state($other)['electric']['enabled'], $state($other)['welfare']['enabled']]);
        Livewire::withQueryParams(['month' => '2026-12'])->test(PayrollDeductions::class)->assertActionHidden('copy');   // โหมดดู
        Livewire::withQueryParams(['month' => '2026-12', 'edit' => 1])->test(PayrollDeductions::class)->callAction('copy');
        $this->assertSame(350.5, $this->line($this->slip(12), 'electric'));
        $this->assertSame(1, PayrollInput::where('month', 12)->count());

        // ใส่ 0 / ว่าง = ลบตัวเลขของเดือน; ค่าติดลบหรือรายการที่ไม่มีอยู่ถูกปฏิเสธ
        $grid->call('setPayrollInput', $id, 'electric', '');
        $this->assertNull($this->line($this->slip(), 'electric'));
        $fresh = fn () => Livewire::withQueryParams(['month' => '2026-11'])->test(PayrollDeductions::class);
        $fresh()->call('setPayrollInput', $id, 'electric', '-5')->assertStatus(422);
        $fresh()->call('tickDeduction', $id, 'nope', true)->assertStatus(422);

        // แท็บเงินเดือนของพนักงานใช้ชุดเดียวกัน และเห็นยอดคงเหลือ
        Livewire::withQueryParams(['month' => '2026-11'])->test(EmployeePay::class, ['record' => $id])
            ->call('tickDeduction', $id, 'loan', true)
            ->call('setDeduction', $id, 'loan', 'principal', '2000')
            ->call('setDeduction', $id, 'loan', 'opening_paid', '500')
            ->call('setPayrollInput', $id, 'absence', '2')
            ->assertSee('รายการหักของคนนี้')->assertSee('1,500.00');                       // คงเหลือ 2,000 − 500
        $slip = $this->slip();
        $this->assertSame([500.0, 1333.33], [$this->line($slip, 'loan'), $this->line($slip, 'absent')]);   // ขาด 2 วัน × 20,000÷30

        // ออกสลิปแล้ว ตัวเลขของเดือนนั้นแก้ไม่ได้
        app(PayrollService::class)->issue($this->admin, 2026, 11);
        $fresh()->call('setPayrollInput', $id, 'absence', '9');
        $this->assertSame(2.0, PayrollInput::where(['employee_id' => $id, 'month' => 11, 'kind' => 'absence'])->value('value'));

        // ผู้ที่ดูรายการหักได้แต่แก้ไม่ได้: เปิดตารางได้ แก้ไม่ได้
        $viewer = User::factory()->create();
        $viewer->assignRole('super_admin');
        $viewer->roles()->detach();
        $viewer->givePermissionTo('deduction.view');
        $this->actingAs($viewer->fresh());
        $this->get('/admin/payroll-deductions')->assertOk()->assertSee('หน้านี้ดูอย่างเดียว');
        Livewire::test(PayrollDeductions::class)->call('tickDeduction', $id, 'electric', false)->assertForbidden();
        $this->assertTrue($state()['electric']['enabled']);
    }

    public function test_for_month_lists_people_employed_in_that_month(): void
    {
        $this->salary(15000);
        $new = Employee::create(['employee_code' => '60002', 'first_name' => 'มาใหม่', 'start_date' => '2026-12-01']);
        $left = Employee::create(['employee_code' => '60003', 'first_name' => 'ออกแล้ว', 'start_date' => '2020-01-01', 'end_date' => '2026-11-10', 'status' => 'resigned']);
        Employee::create(['employee_code' => '60004', 'first_name' => 'ออกนานแล้ว', 'status' => 'resigned']);
        $this->salary(30000, $left);

        $rows = app(PayrollService::class)->forMonth($this->admin, 2026, 11)->keyBy(fn ($row) => $row['employee']->employee_code);
        $this->assertEquals(['60001', '60003'], $rows->keys()->sort()->values()->all());
        $this->assertSame(10000.0, collect($rows['60003']['slip']['lines'])->firstWhere('code', 'salary')['amount']);   // 10 วัน
        $this->assertNotNull($new);
    }
}
