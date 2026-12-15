<?php

namespace Tests\Feature;

use App\Exports\AttendanceReportExport;
use App\Filament\Pages\AttendanceReport;
use App\Filament\Widgets\MyDay;
use App\Filament\Widgets\TeamToday;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\PayPeriod;
use App\Models\Shift;
use App\Models\TimeAdjustment;
use App\Models\User;
use App\Services\AttendanceProcessor;
use App\Services\AttendanceSummary;
use App\Services\LeaveService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class PeriodReportTest extends TestCase
{
    use RefreshDatabase;

    private Employee $boss;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-18 10:00:00');
        config(['hr.rules.lunch_scan_required' => false]); // fixture สแกนแค่เข้า/ออก — กฎสแกนพักทดสอบใน AttendanceProcessorTest
        CarbonImmutable::setTestNow('2026-09-18 10:00:00');
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);

        Shift::create([
            'code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true,
        ]);
        $department = Department::create(['code' => 'D012', 'name' => 'ฝ่ายก่อสร้างโครงการ Alpha', 'type' => 'project']);
        $this->boss = Employee::create(['employee_code' => 'B1', 'scan_pin' => '1', 'first_name' => 'หัวหน้า', 'department_id' => $department->id]);
        $this->staff = Employee::create(['employee_code' => 'S1', 'scan_pin' => '2', 'first_name' => 'ลูกทีม', 'manager_id' => $this->boss->id, 'department_id' => $department->id]);
    }

    private function user(?Employee $employee, string $role): User
    {
        $user = User::factory()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);

        return $user;
    }

    private function day(string $date): ?AttendanceDay
    {
        return AttendanceDay::where('employee_id', $this->staff->id)->whereDate('work_date', $date)->first();
    }

    public function test_approved_adjustment_becomes_manual_punch_and_cancel_removes_it(): void
    {
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-16 07:55:00']);
        app(AttendanceProcessor::class)->processDay($this->staff, CarbonImmutable::parse('2026-09-16'));
        $this->assertSame('incomplete', $this->day('2026-09-16')->status);

        $adjust = TimeAdjustment::create(['employee_id' => $this->staff->id, 'work_date' => '2026-09-16', 'punch_time' => '17:10', 'direction' => 'out', 'reason' => 'ลืมสแกนออก']);
        $adjust->syncPunch();
        $this->assertSame(1, AttendancePunch::count()); // ยังไม่อนุมัติ = ยังไม่มี punch

        $adjust->decide($this->user($this->boss, 'manager'), true);     // ลำดับ 1 — ยังรอฝ่ายบุคคล
        $adjust->syncPunch();
        $this->assertSame(1, AttendancePunch::count());

        $adjust->decide($this->user(null, 'hr'), true);
        $adjust->syncPunch();

        $this->assertSame('manual', AttendancePunch::latest('id')->first()->source);
        $this->assertSame('present', $this->day('2026-09-16')->status);
        $this->assertSame(0.0, $this->day('2026-09-16')->absent_days);

        $adjust->cancel($this->user(null, 'hr'));
        $adjust->syncPunch();

        $this->assertSame(1, AttendancePunch::count());                 // punch manual ถูกถอน, ข้อมูลจากเครื่องยังอยู่
        $this->assertSame('incomplete', $this->day('2026-09-16')->status);
    }

    public function test_locked_period_freezes_days_and_blocks_requests(): void
    {
        Carbon::setTestNow('2026-10-05 10:00:00');
        CarbonImmutable::setTestNow('2026-10-05 10:00:00');
        $hr = $this->user(null, 'hr');
        $pending = LeaveRequest::create([
            'employee_id' => $this->staff->id, 'leave_type_id' => LeaveType::where('code', '11')->value('id'),
            'start_date' => '2026-09-16', 'end_date' => '2026-09-16', 'day_part' => 'full', 'days' => 1,
        ]);

        $period = PayPeriod::forMonth(2026, 9);                              // รอบตัดยอด 26 ส.ค. – 25 ก.ย.
        $this->assertSame('2026-08-26', $period->start_date->toDateString());
        $this->assertSame('2026-09-25', $period->end_date->toDateString());
        $this->assertSame(1, $period->pendingCounts()['ใบลา']);
        $period->lock($hr);

        $this->assertTrue($period->fresh()->isLocked());
        $this->assertSame('absent', $this->day('2026-09-16')->status);      // lock คำนวณให้ก่อนตรึง
        $this->assertTrue($this->day('2026-09-16')->is_locked);

        // งวดปิดแล้ว: อนุมัติ/ยกเลิก/ยื่นย้อนเข้าไปไม่ได้ และคำนวณทับไม่ได้
        $this->assertFalse($pending->canBeDecidedBy($hr));
        $this->assertFalse($pending->canBeCancelledBy($hr));
        $errors = app(LeaveService::class)->validate($this->staff, LeaveType::where('code', '11')->first(), CarbonImmutable::parse('2026-09-25'), CarbonImmutable::parse('2026-09-25'), 'full', true);
        $this->assertStringContainsString('งวดที่ปิด', implode(' ', $errors));
        // 26 ก.ย. เป็นของงวด ต.ค. แล้ว — ยังไม่ล็อก
        $errors = app(LeaveService::class)->validate($this->staff, LeaveType::where('code', '11')->first(), CarbonImmutable::parse('2026-09-26'), CarbonImmutable::parse('2026-09-26'), 'full', true);
        $this->assertStringNotContainsString('งวดที่ปิด', implode(' ', $errors));

        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-16 08:00:00']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-16 17:00:00']);
        app(AttendanceProcessor::class)->processRange(CarbonImmutable::parse('2026-09-16'), CarbonImmutable::parse('2026-09-16'));
        $this->assertSame('absent', $this->day('2026-09-16')->status);

        $period->fresh()->unlock();
        app(AttendanceProcessor::class)->processRange(CarbonImmutable::parse('2026-09-16'), CarbonImmutable::parse('2026-09-16'));
        $this->assertSame('present', $this->day('2026-09-16')->status);
        $this->assertTrue($pending->fresh()->canBeDecidedBy($hr));
    }

    public function test_summary_totals_and_scope(): void
    {
        // 14 ก.ย. มาปกติ + OT 1.5 ชม. | 15 ก.ย. สาย 20 นาที | 16 ก.ย. ลาไม่รับค่าจ้าง | 17 ก.ย. ขาด
        foreach (['2026-09-14 07:50:00', '2026-09-14 19:00:00', '2026-09-15 08:20:00', '2026-09-15 17:00:00'] as $at) {
            AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => $at]);
        }
        OtRequest::create(['employee_id' => $this->staff->id, 'work_date' => '2026-09-14', 'start_time' => '17:30', 'end_time' => '19:00', 'rate' => 1.5, 'requested_minutes' => 90])
            ->forceFill(['status' => 'approved'])->save();
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => LeaveType::where('code', '02')->value('id'),
            'start_date' => '2026-09-16', 'end_date' => '2026-09-16', 'day_part' => 'full', 'days' => 1])->forceFill(['status' => 'approved'])->save();
        app(AttendanceProcessor::class)->processRange(CarbonImmutable::parse('2026-09-14'), CarbonImmutable::parse('2026-09-17'));

        $rows = app(AttendanceSummary::class)->rows($this->user(null, 'hr'), CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-30'));
        $row = $rows->firstWhere('employee_code', 'S1');

        $this->assertSame(2, $row['present_days']);
        $this->assertSame(1, $row['late_count']);
        $this->assertSame(20, $row['late_minutes']);
        $this->assertSame(1.0, $row['absent_days']);
        $this->assertSame(1.0, $row['leave_unpaid_days']);
        $this->assertSame(0.0, $row['leave_paid_days']);
        $this->assertSame(1.5, $row['ot_1.5']);
        $this->assertSame('ฝ่ายก่อสร้างโครงการ Alpha', $row['department']);

        // หัวหน้าเห็นตัวเอง + ลูกทีม, พนักงานเห็นแค่ตัวเอง
        $this->assertSame(['B1', 'S1'], app(AttendanceSummary::class)->rows($this->user($this->boss, 'manager'), CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-30'))->pluck('employee_code')->all());
        $this->assertSame(['S1'], app(AttendanceSummary::class)->rows($this->user($this->staff, 'employee'), CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-30'))->pluck('employee_code')->all());
    }

    public function test_report_page_export_and_new_pages_render(): void
    {
        Excel::fake();
        $this->actingAs($this->user(null, 'hr'));

        Livewire::test(AttendanceReport::class)->assertOk()->assertSee('S1')->callAction('export');
        Excel::assertDownloaded('attendance-2026-09.xlsx', fn (AttendanceReportExport $export) => count($export->sheets()) === 2);
        Livewire::withQueryParams(['month' => 'abc'])->test(AttendanceReport::class)->assertOk()->assertSet('month', '2026-09'); // ?month= ผิดรูปแบบ = เดือนนี้

        foreach (['', 'requests/time-adjustments', 'requests/time-adjustments/create', 'pay-periods', 'attendance-report', 'organization/departments', 'organization/departments/create', 'scanners/devices'] as $page) {
            $this->get("/admin/{$page}")->assertOk();
        }
        $this->assertSame(4, PayPeriod::count()); // หน้า งวด สร้างงวดย้อนหลัง 3 เดือน + เดือนนี้ให้เอง

        // พนักงาน: ไม่เห็นรายงาน/งวด แต่ dashboard + ยื่นปรับเวลาได้
        $this->actingAs($this->user($this->staff, 'employee'));
        $this->get('/admin')->assertOk();
        $this->get('/admin/requests/time-adjustments/create')->assertOk();
        $this->get('/admin/attendance-report')->assertForbidden();
        $this->get('/admin/pay-periods')->assertForbidden();

        // หัวหน้า: dashboard มีตารางแยกหน่วยงาน
        $this->actingAs($this->user($this->boss, 'manager'));
        $this->get('/admin')->assertOk();
        Livewire::test(TeamToday::class)->assertOk()->assertSee('Alpha')->assertSee('ต้องทำต่อ');
        Livewire::test(MyDay::class)->assertOk()->assertSee('เวลาของฉัน');
    }
}
