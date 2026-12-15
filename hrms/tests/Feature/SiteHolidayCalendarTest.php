<?php

namespace Tests\Feature;

use App\Filament\Resources\Employees\Widgets\EmployeeLeaveStats;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\SiteOffQuota;
use App\Models\User;
use App\Services\AttendanceProcessor;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\Holidays2027Seeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** ปฏิทินวันหยุด 2 ชนิด (สำนักงาน / ไซต์งาน) + แผนโควตาวันหยุดไซต์งาน */
class SiteHolidayCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_site_only_holiday_applies_to_site_staff_only(): void
    {
        CarbonImmutable::setTestNow('2026-09-18 10:00:00');
        Carbon::setTestNow('2026-09-18 10:00:00');
        Shift::create(['code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $office = Employee::create(['employee_code' => '1', 'scan_pin' => '1', 'first_name' => 'สำนักงาน']);
        $site = Employee::create(['employee_code' => '2', 'scan_pin' => '2', 'first_name' => 'ไซต์', 'holiday_calendar' => 'site']);
        Holiday::create(['date' => '2026-09-15', 'name' => 'วันหยุดหลังจ่ายค่าแรง', 'type' => 'payday', 'calendar' => 'site']);
        Holiday::create(['date' => '2026-09-16', 'name' => 'ทุกคน']);

        $processor = app(AttendanceProcessor::class);
        $processor->processRange(CarbonImmutable::parse('2026-09-15'), CarbonImmutable::parse('2026-09-16'));
        $status = fn (Employee $e, string $date) => AttendanceDay::where('employee_id', $e->id)->whereDate('work_date', $date)->value('status');

        $this->assertSame('absent', $status($office, '2026-09-15'));
        $this->assertSame('holiday', $status($site, '2026-09-15'));
        $this->assertSame('holiday', $status($office, '2026-09-16'));
        $this->assertSame('holiday', $processor->processDay($site->fresh(), CarbonImmutable::parse('2026-09-15'))->status);
        $this->assertSame('absent', $processor->processDay($office->fresh(), CarbonImmutable::parse('2026-09-15'))->status);
    }

    public function test_2570_announcements_seed_21_office_and_42_site_days(): void
    {
        $this->seed(Holidays2027Seeder::class);
        $office = new Employee(['holiday_calendar' => 'office']);
        $site = new Employee(['holiday_calendar' => 'site']);

        $this->assertSame(21, Holiday::for($office)->whereYear('date', 2027)->count());
        $this->assertSame(42, Holiday::for($site)->whereYear('date', 2027)->count());

        $this->seed(RolePermissionSeeder::class);
        $hr = User::factory()->create();
        $hr->assignRole('hr');
        $this->actingAs($hr)->get('/admin/leave-calendar?month=2027-01')->assertOk()
            ->assertSee('สำนักงาน 21 · ไซต์งาน 42 วัน')->assertSee('วันหยุดหลังจ่ายค่าแรง');
    }

    public function test_import_site_quota_from_hr_sheet(): void
    {
        $employee = Employee::create(['employee_code' => '68005', 'first_name' => 'จักรกฤษณ์', 'last_name' => 'ยาวนานยิ่งยง']);
        $other = Employee::create(['employee_code' => '63001', 'first_name' => 'Aye', 'last_name' => 'Ko Test']);

        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('ปี2570');
        $sheet->fromArray([
            ['สรุปวันหยุดหน้างานประจำปี 2570'],
            [null],
            ['ลำดับ', 'ชื่อ - สกุล', 'ตำแหน่ง', 'ธันวาคม 69', 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'],
            [1, 'นายจักรกฤษณ์ ยาวนานยิ่งยง', 'โฟร์แมน', 2, 1, 2, 1, 2, 1, 2, 1, 2, 1, 2, 1, 2],
            [2, 'นายAye Min  Zaw', 'ขับรถ', 2, 2, 1, 2, 1, 2, 1, 2, 1, 2, 1, 2, 1],
            [3, 'นายไม่มี ในระบบ', 'สโตร์', 1, 2, 1, 2, 1, 2, 1, 2, 1, 2, 1, 2, 1],
        ]);
        $file = tempnam(sys_get_temp_dir(), 'quota').'.xlsx';
        (new Xlsx($book))->save($file);

        $this->artisan('hr:import-site-quota', ['file' => $file])
            ->expectsOutputToContain('จับคู่ด้วยชื่อต้น')
            ->expectsOutputToContain('นายไม่มี ในระบบ')
            ->assertSuccessful();
        @unlink($file);

        $this->assertSame('site', $employee->fresh()->holiday_calendar);
        $this->assertSame('site', $other->fresh()->holiday_calendar);
        $quota = SiteOffQuota::where('employee_id', $employee->id)->orderBy('month')->pluck('days')->all();
        $this->assertSame([3, 4, 3, 4, 3, 4, 3, 4, 3, 4, 3, 4], $quota);
        $this->assertSame(42, (int) SiteOffQuota::where('employee_id', $other->id)->whereYear('month', 2027)->sum('days'));

        // ประกาศล่วงหน้า: ธ.ค. 2569 เลือกดูปี 2570 ได้
        Carbon::setTestNow('2026-12-05 09:00:00');
        $this->seed(RolePermissionSeeder::class);
        $hr = User::factory()->create();
        $hr->assignRole('hr');
        $this->actingAs($hr)->get("/admin/employees/{$employee->id}/leave")->assertOk()->assertDontSee('โควตาวันหยุดไซต์งาน');
        Livewire::test(EmployeeLeaveStats::class, ['record' => $employee])->set('year', 2027)
            ->assertSee('โควตาวันหยุดไซต์งาน 42 วัน')->assertSee('ม.ค. 3');
    }
}
