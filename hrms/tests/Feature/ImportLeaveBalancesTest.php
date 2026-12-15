<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveOpeningBalance;
use App\Models\LeaveType;
use App\Services\LeaveService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportLeaveBalancesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-18 10:00:00');
        CarbonImmutable::setTestNow('2026-09-18 10:00:00');
        $this->seed(LeaveTypeSeeder::class);
    }

    private function import(string ...$lines): string
    {
        $path = tempnam(sys_get_temp_dir(), 'lq');
        file_put_contents($path, "# comment\n".implode("\n", $lines)."\n");
        $this->artisan('hr:import-leave-balances', ['file' => $path, '--year' => 2026])->assertSuccessful();

        return $path;
    }

    public function test_balances_match_legacyhr_after_import(): void
    {
        $old = Employee::create(['employee_code' => '61001', 'first_name' => 'เก่า']);
        $new = Employee::create(['employee_code' => '69003', 'first_name' => 'ใหม่']);

        // 61001: ลากิจ 3/7 + ฉุกเฉิน 1/7 (โควตาร่วม), พักร้อน 9.5/10.5 (มียกยอด) | 69003: ป่วย 0/15 (pro-rate ปีแรก), ฉุกเฉินไม่รับค่าจ้าง 0/5
        $path = $this->import(
            '61001|15/03/2018|12/07/2018|3/7|0/0|0.89/30|9.5/10.5|0/0|1/7|1.5/30|0/7|0/0',
            '69003|04/05/2026|31/08/2026|0/0|0/0|0/15|0/0|0/0|0/0|2/15|0/5|1.38/0',
            '99999|01/01/2020|01/05/2020|0/7|0/0|0/30|0/6|0/0|0/7|0/30|0/7|0/0',
        );
        $service = app(LeaveService::class);
        $type = fn (string $code) => LeaveType::where('code', $code)->first();

        $this->assertSame('2018-03-15', $old->fresh()->start_date->toDateString());
        $this->assertSame('2018-07-12', $old->fresh()->probation_end_date->toDateString());

        $personal = $service->balance($old->fresh(), $type('01'), 2026);
        $this->assertSame(7.0, $personal['entitlement']);
        $this->assertSame(4.0, $personal['used']);                  // 3 + 1 (โควตาร่วม)
        $this->assertSame(3.0, $personal['remaining']);
        $this->assertSame($personal, $service->balance($old->fresh(), $type('10'), 2026));

        $vacation = $service->balance($old->fresh(), $type('06'), 2026);
        $this->assertSame(10.5, $vacation['entitlement']);          // กติการะบบใหม่ให้ 10 — ใช้ค่าจาก LegacyHR ในปีย้ายระบบ
        $this->assertSame(1.0, $vacation['remaining']);

        $this->assertSame(15.0, $service->balance($new->fresh(), $type('03'), 2026)['entitlement']);
        $this->assertSame(0.0, $service->balance($new->fresh(), $type('01'), 2026)['entitlement']); // ยังไม่ครบ 4 เดือน
        $this->assertSame(5.0, $service->balance($new->fresh(), $type('02'), 2026)['entitlement']); // ไม่รับค่าจ้าง = ปีละ 5 วัน (ยอดยกมาโควตา 0 ไม่ทับ)

        // ปีถัดไปกลับไปใช้กติกาปกติ
        $this->assertSame(10.0, $service->balance($old->fresh(), $type('06'), 2027)['entitlement']);

        // รันซ้ำไม่เบิ้ล
        $this->artisan('hr:import-leave-balances', ['file' => $path, '--year' => 2026]);
        $this->assertSame(16, LeaveOpeningBalance::count());
    }

    public function test_new_hire_without_confirm_date_is_probation_and_quota_blocks_overuse(): void
    {
        $employee = Employee::create(['employee_code' => '68008', 'first_name' => 'ลาเต็ม']);
        $trial = Employee::create(['employee_code' => '69017', 'first_name' => 'ทดลองงาน']);
        $this->import(
            '68008|10/05/2025|06/09/2025|7/7|2/0|3/30|2/2.5|0/0|0/7|6/30|0/7|2.5/0',
            '69017|18/08/2026|-|0/0|0/0|0/11|0/0|0/0|0/0|0/0|0/3|0/0',
        );

        $this->assertSame('probation', $trial->fresh()->status);
        $this->assertSame('active', $employee->fresh()->status);

        $errors = app(LeaveService::class)->validate($employee->fresh(), LeaveType::where('code', '01')->first(),
            CarbonImmutable::parse('2026-10-05'), CarbonImmutable::parse('2026-10-05'), 'full');
        $this->assertStringContainsString('โควตาไม่พอ', implode(' ', $errors)); // ใช้ครบ 7/7 ใน LegacyHR แล้ว
    }
}
