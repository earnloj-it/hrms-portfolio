<?php

namespace Tests\Feature;

use App\Filament\Pages\AttendanceReport;
use App\Filament\Pages\AttendanceTimeline;
use App\Filament\Pages\DisciplineReport;
use App\Filament\Pages\LeaveCalendar;
use App\Filament\Resources\AttendanceDays\Pages\ListAttendanceDays;
use App\Filament\Resources\AttendancePunches\Pages\ListAttendancePunches;
use App\Filament\Resources\Employees\Widgets\EmployeeLeaveStats;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\User;
use App\Support\ThaiDate;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DateFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 10:00:00');
        CarbonImmutable::setTestNow('2026-11-30 10:00:00');
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');
        $this->actingAs($admin);
    }

    public function test_labels_are_thai_buddhist_era(): void
    {
        $this->assertSame('พฤศจิกายน 2569', ThaiDate::label('month', '2026-11'));
        $this->assertSame('จันทร์ 30 พ.ย. 2569', ThaiDate::label('day', '2026-11-30'));
        $this->assertSame('ปี 2569', ThaiDate::label('year', '2026'));
        $this->assertSame('ทั้งหมด', ThaiDate::label('year', null));
        $this->assertSame('1 – 30 พ.ย. 2569', ThaiDate::label('range', ['from' => '2026-11-01', 'until' => '2026-11-30']));
        $this->assertSame('26 ธ.ค. 2569 – 25 ม.ค. 2570', ThaiDate::label('range', ['from' => '2026-12-26', 'until' => '2027-01-25']));
        $this->assertSame('ทุกวัน', ThaiDate::label('range', null));
    }

    public function test_every_page_uses_the_same_date_picker(): void
    {
        foreach ([LeaveCalendar::class, AttendanceTimeline::class, AttendanceReport::class, DisciplineReport::class] as $page) {
            Livewire::test($page)->assertSeeHtml('pbDate(')->assertDontSeeHtml('type="month"')->assertDontSeeHtml('type="date"');
        }
        foreach ([ListAttendanceDays::class, ListAttendancePunches::class] as $page) {
            Livewire::test($page)->assertSeeHtml('pbDate(');
        }
        $employee = Employee::create(['employee_code' => '9', 'first_name' => 'ก']);
        Livewire::test(EmployeeLeaveStats::class, ['record' => $employee])->assertSeeHtml('pbDate(')->assertSee('ปี 2569')->set('year', '2025')->assertSet('year', 2025);
        // งวดปัจจุบันหลังวันตัดยอด = งวดเดือนถัดไป
        Livewire::withQueryParams(['mode' => 'cycle'])->test(AttendanceTimeline::class)->assertSee('รอบนี้')->assertSee('26 พ.ย. – 25 ธ.ค.');
        $this->assertStringContainsString('/js/app/pb-date-', $this->get('/admin')->getContent());
    }

    public function test_range_filter_defaults_to_this_month_and_can_be_changed_or_cleared(): void
    {
        $shift = Shift::create(['code' => 'D', 'name' => 'ปกติ', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $employee = Employee::create(['employee_code' => '1', 'scan_pin' => '1', 'first_name' => 'ก']);
        $days = collect(['2026-10-31', '2026-11-01', '2026-11-30'])->map(fn ($date) => AttendanceDay::create(['employee_id' => $employee->id, 'work_date' => $date, 'shift_id' => $shift->id, 'day_type' => 'workday', 'status' => 'present']));

        Livewire::test(ListAttendanceDays::class)
            ->assertCanSeeTableRecords([$days[1], $days[2]])->assertCanNotSeeTableRecords([$days[0]])
            ->set('tableFilters.date.range', ['from' => '2026-10-31', 'until' => '2026-11-01'])
            ->assertCanSeeTableRecords([$days[0], $days[1]])->assertCanNotSeeTableRecords([$days[2]])
            ->set('tableFilters.date.range', ['from' => null, 'until' => null])
            ->assertCanSeeTableRecords($days);

        // การสแกน (ข้อมูลดิบ) ดูทีละวัน: เปิดมาที่วันล่าสุดที่มีสแกน แล้วเลื่อนวันได้ (ดู ScanLogTest)
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '1', 'punched_at' => '2026-10-31 08:01:00']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '1', 'punched_at' => '2026-11-30 08:02:00']);
        Livewire::test(ListAttendancePunches::class)->assertSet('date', '2026-11-30')->assertSee('08:02')->assertDontSee('08:01')
            ->set('date', '2026-10-31')->assertSee('08:01')->assertDontSee('08:02');
    }

    public function test_year_filter_and_process_action(): void
    {
        $this2026 = Holiday::create(['date' => '2026-04-13', 'name' => 'สงกรานต์ 69']);
        $next = Holiday::create(['date' => '2027-04-13', 'name' => 'สงกรานต์ 70']);
        // วันหยุดประจำปีอยู่ในแผงของหน้าปฏิทินลา: แสดงเฉพาะปีที่กำลังดู เลื่อนปีได้
        Livewire::withQueryParams(['month' => '2026-04'])->test(LeaveCalendar::class)
            ->assertSee($this2026->name)->assertDontSee($next->name)
            ->call('shiftYear', 1)->assertSet('month', '2027-04')->assertSee($next->name)->assertDontSee($this2026->name);

        Shift::create(['code' => 'D', 'name' => 'ปกติ', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        Employee::create(['employee_code' => '1', 'scan_pin' => '1', 'first_name' => 'ก']);
        Livewire::test(ListAttendanceDays::class)
            ->callAction('process', data: ['range' => ['from' => '2026-11-23', 'until' => '2026-11-24']])->assertHasNoFormErrors();
        $this->assertSame(2, AttendanceDay::count());
    }
}
