<?php

namespace Tests\Feature;

use App\Filament\Pages\PendingWork;
use App\Filament\Resources\LeaveRequests\Pages\CreateLeaveRequest;
use App\Filament\Resources\LeaveRequests\Pages\ListLeaveRequests;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\HolidayMove;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceProcessor;
use App\Services\LeaveService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LeaveAndOtTest extends TestCase
{
    use RefreshDatabase;

    private Employee $boss;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-18 10:00:00');          // ศุกร์
        CarbonImmutable::setTestNow('2026-09-18 10:00:00');
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);

        Shift::create([
            'code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true,
        ]);
        $this->boss = Employee::create(['employee_code' => 'B1', 'scan_pin' => '1', 'first_name' => 'หัวหน้า', 'start_date' => '2015-01-01']);
        $this->staff = Employee::create(['employee_code' => 'S1', 'scan_pin' => '2', 'first_name' => 'ลูกทีม', 'start_date' => '2020-06-01', 'manager_id' => $this->boss->id]);
    }

    private function user(?Employee $employee, string $role): User
    {
        $user = User::factory()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);

        return $user;
    }

    private function type(string $code): LeaveType
    {
        return LeaveType::where('code', $code)->firstOrFail();
    }

    private function leave(string $code, string $start, string $end, string $status = 'pending', string $part = 'full'): LeaveRequest
    {
        $request = LeaveRequest::create([
            'employee_id' => $this->staff->id, 'leave_type_id' => $this->type($code)->id,
            'start_date' => $start, 'end_date' => $end, 'day_part' => $part,
            'days' => app(LeaveService::class)->countDays($this->staff, CarbonImmutable::parse($start), CarbonImmutable::parse($end), $part),
        ]);
        $request->forceFill(['status' => $status])->save();

        return $request;
    }

    public function test_count_days_skips_weekly_off_and_holidays(): void
    {
        Holiday::create(['date' => '2026-09-23', 'name' => 'หยุดทดสอบ']);
        $service = app(LeaveService::class);

        // จ 21 – อา 27 ก.ย.: ทำงาน จ–ส = 6 วัน, หัก holiday พุธ = 5
        $this->assertSame(5.0, $service->countDays($this->staff, CarbonImmutable::parse('2026-09-21'), CarbonImmutable::parse('2026-09-27')));
        $this->assertSame(0.5, $service->countDays($this->staff, CarbonImmutable::parse('2026-09-21'), CarbonImmutable::parse('2026-09-21'), 'am'));

        // ย้ายวันหยุดพุธ 23 ไปศุกร์ 25: ลาวันพุธนับ 1 วัน (กลายเป็นวันทำงาน) ลาวันศุกร์ไม่นับ
        HolidayMove::apply('2026-09-23', '2026-09-25', [$this->staff->id]);
        $day = fn (string $date) => $service->countDays($this->staff, CarbonImmutable::parse($date), CarbonImmutable::parse($date));
        $this->assertSame([1.0, 0.0], [$day('2026-09-23'), $day('2026-09-25')]);
    }

    public function test_entitlement_follows_tenure_and_employment_type(): void
    {
        $vacation = $this->type('06');

        $this->assertSame(8.0, $vacation->entitlementFor($this->staff, CarbonImmutable::today()));   // 75 เดือน → 72 ด.=8
        $this->assertSame(10.0, $vacation->entitlementFor($this->boss, CarbonImmutable::today()));   // > 96 เดือน

        $newbie = Employee::create(['employee_code' => 'N1', 'first_name' => 'ใหม่', 'start_date' => '2026-06-01']);
        $this->assertSame(0.0, $vacation->entitlementFor($newbie, CarbonImmutable::today()));        // ยังไม่ถึง 12 เดือน

        $lumpsum = Employee::create(['employee_code' => 'L1', 'first_name' => 'เหมา', 'employment_type' => 'lumpsum', 'start_date' => '2020-01-01']);
        $this->assertSame(0.0, $this->type('01')->entitlementFor($lumpsum, CarbonImmutable::today())); // ลาได้ค่าจ้าง ไม่มี rule = ไม่มีสิทธิ์
        $this->assertSame(5.0, $this->type('02')->entitlementFor($lumpsum, CarbonImmutable::today())); // ลาไม่รับค่าจ้าง = ปีละ 5 วัน ทุกประเภทพนักงาน
    }

    public function test_timing_rules(): void
    {
        $service = app(LeaveService::class);
        $validate = fn (string $code, string $start) => $service->validate($this->staff, $this->type($code), CarbonImmutable::parse($start), CarbonImmutable::parse($start), 'full');

        $this->assertNotEmpty($validate('06', '2026-09-22'));  // พักร้อนต้องล่วงหน้า 7 วัน
        $this->assertEmpty($validate('06', '2026-09-28'));
        $this->assertEmpty($validate('11', '2026-09-14'));     // ป่วย ย้อนหลังได้ 7 วัน
        $this->assertNotEmpty($validate('11', '2026-09-08'));
        $this->assertNotEmpty($validate('02', '2026-09-17'));  // ลากิจย้อนหลังไม่ได้

        // HR คีย์แทนย้อนหลังได้
        $this->assertEmpty($service->validate($this->staff, $this->type('06'), CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-01'), 'full', bypassTiming: true));
    }

    public function test_shared_quota_overlap_and_consecutive_limit(): void
    {
        $service = app(LeaveService::class);
        $this->leave('01', '2026-03-02', '2026-03-06', 'approved');   // ลากิจ 5 วัน
        $this->leave('10', '2026-04-01', '2026-04-01', 'pending');    // ฉุกเฉิน 1 วัน — กินโควตาก้อนเดียวกัน (7)

        $balance = $service->balance($this->staff, $this->type('10'), 2026);
        $this->assertSame(['entitlement' => 7.0, 'used' => 5.0, 'pending' => 1.0, 'remaining' => 1.0], $balance);

        $errors = $service->validate($this->staff, $this->type('01'), CarbonImmutable::parse('2026-10-05'), CarbonImmutable::parse('2026-10-06'), 'full');
        $this->assertStringContainsString('โควตาไม่พอ', implode(' ', $errors));

        $errors = $service->validate($this->staff, $this->type('02'), CarbonImmutable::parse('2026-04-01'), CarbonImmutable::parse('2026-04-01'), 'full', bypassTiming: true);
        $this->assertStringContainsString('มีใบลาช่วงวันดังกล่าวอยู่แล้ว', implode(' ', $errors));

        $errors = $service->validate($this->staff, $this->type('10'), CarbonImmutable::parse('2026-09-18'), CarbonImmutable::parse('2026-09-19'), 'full');
        $this->assertStringContainsString('ติดต่อกันได้ไม่เกิน 1 วัน', implode(' ', $errors));
    }

    public function test_who_can_decide(): void
    {
        $request = $this->leave('11', '2026-09-17', '2026-09-17');
        $bossUser = $this->user($this->boss, 'manager');
        $staffUser = $this->user($this->staff, 'employee');
        $otherManager = $this->user(Employee::create(['employee_code' => 'M2', 'first_name' => 'หัวหน้าอื่น']), 'manager');
        $hr = $this->user(null, 'hr');

        $this->assertTrue($request->canBeDecidedBy($bossUser));
        $this->assertFalse($request->canBeDecidedBy($staffUser));      // อนุมัติของตัวเองไม่ได้
        $this->assertFalse($request->canBeDecidedBy($otherManager));   // ไม่ใช่สายบังคับบัญชา
        $this->assertTrue($request->canBeDecidedBy($hr));
        $this->assertTrue($request->canBeCancelledBy($staffUser));

        $this->assertSame(1, LeaveRequest::awaiting($bossUser)->count());
        $this->assertSame(0, LeaveRequest::awaiting($otherManager)->count());

        $request->decide($bossUser, true);                             // ลาป่วย: หัวหน้า = ลำดับ 1 แล้วรอฝ่ายบุคคล (ลำดับ 2)
        $this->assertSame(['pending', $bossUser->id], [$request->fresh()->status, $request->fresh()->approved1_by]);
        $this->assertFalse($request->fresh()->canBeDecidedBy($bossUser));
        $this->assertSame([0, 1], [LeaveRequest::awaiting($bossUser)->count(), LeaveRequest::awaiting($hr)->count()]);

        $request->decide($hr, true);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertFalse($request->fresh()->canBeDecidedBy($hr));    // ตัดสินแล้วตัดสินซ้ำไม่ได้
        $this->assertFalse($request->fresh()->canBeCancelledBy($staffUser));
        $this->assertTrue($request->fresh()->canBeCancelledBy($hr));
    }

    public function test_personal_leave_needs_the_line_director_as_second_level(): void
    {
        $director = Employee::create(['employee_code' => 'D1', 'first_name' => 'กรรมการ']);
        $this->staff->update(['director_id' => $director->id]);
        $bossUser = $this->user($this->boss, 'manager');
        $directorUser = $this->user($director, 'manager');
        $hr = $this->user(null, 'hr');

        $request = $this->leave('01', '2026-10-05', '2026-10-05');       // ลากิจ → ลำดับ 2 = กรรมการที่กำกับสายงาน
        $this->assertFalse($request->canBeDecidedBy($directorUser));      // ยังไม่ผ่านลำดับ 1
        $request->decide($hr, true);                                      // HR บันทึกแทนลำดับ 1 ได้ แต่แทนกรรมการไม่ได้
        $this->assertSame('pending', $request->status);
        $this->assertFalse($request->canBeDecidedBy($hr));
        $this->assertTrue($request->canBeDecidedBy($directorUser));
        $this->assertSame([$request->id], LeaveRequest::awaiting($directorUser)->pluck('id')->all());
        $this->assertSame(0, LeaveRequest::awaiting($hr)->count());

        $request->decide($directorUser, true);
        $this->assertSame(['approved', $hr->id, $directorUser->id], [$request->status, $request->approved1_by, $request->decided_by]);

        $rejected = $this->leave('01', '2026-10-06', '2026-10-06');       // ไม่อนุมัติที่ลำดับใด = จบ
        $rejected->decide($bossUser, false, 'งานเร่ง');
        $this->assertSame('rejected', $rejected->status);

        $this->staff->update(['director_id' => null]);                    // ยังไม่กำหนดกรรมการ → ฝ่ายบุคคลอนุมัติครั้งเดียวจบ
        $direct = $this->leave('01', '2026-10-07', '2026-10-07');
        $direct->decide($hr, true);
        $this->assertSame('approved', $direct->status);

        $this->assertSame(['in' => '08:00', 'break_out' => '12:00', 'break_in' => '13:00', 'out' => '17:00'], Shift::first()->scanPoints());
    }

    public function test_approved_leave_offsets_absence_in_attendance(): void
    {
        $processor = app(AttendanceProcessor::class);
        $date = CarbonImmutable::parse('2026-09-16');
        $this->assertSame('absent', $processor->processDay($this->staff, $date)->status);

        $request = $this->leave('11', '2026-09-16', '2026-09-16', 'approved');
        app(LeaveService::class)->reprocess($request);

        $day = $this->staff->fresh()->load('shift')->id ? AttendanceDay::where('employee_id', $this->staff->id)->whereDate('work_date', $date)->first() : null;
        $this->assertSame('leave', $day->status);
        $this->assertSame(0.0, $day->absent_days);
        $this->assertSame(1.0, $day->leave_days);

        // ยกเลิกใบลา → กลับเป็นขาดงาน
        $request->cancel($this->user(null, 'hr'));
        app(LeaveService::class)->reprocess($request);
        $this->assertSame('absent', $day->fresh()->status);
    }

    public function test_half_day_morning_leave_ignores_lateness(): void
    {
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-16 12:55:00']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-16 17:02:00']);
        $this->leave('11', '2026-09-16', '2026-09-16', 'approved', 'am');

        $day = app(AttendanceProcessor::class)->processDay($this->staff, CarbonImmutable::parse('2026-09-16'));

        $this->assertSame('present', $day->status);
        $this->assertSame(0, $day->late_minutes);
        $this->assertSame(0.5, $day->leave_days);
    }

    public function test_ot_counts_only_approved_and_only_scanned_overlap(): void
    {
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-16 07:58:00']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-16 19:30:00']);
        $ot = OtRequest::create([
            'employee_id' => $this->staff->id, 'work_date' => '2026-09-16', 'start_time' => '17:30', 'end_time' => '20:00',
            'rate' => 1.5, 'requested_minutes' => 150,
        ]);
        $processor = app(AttendanceProcessor::class);

        $this->assertSame(0, $processor->processDay($this->staff, CarbonImmutable::parse('2026-09-16'))->ot_minutes); // ยังไม่อนุมัติ

        $ot->decide($this->user($this->boss, 'manager'), true);
        $day = $processor->processDay($this->staff, CarbonImmutable::parse('2026-09-16'));

        $this->assertSame(120, $day->ot_minutes);              // ขอถึง 20:00 แต่สแกนออก 19:30
        $this->assertSame(120, $ot->fresh()->actual_minutes);
    }

    public function test_employee_submits_leave_through_the_form_and_rules_block_bad_requests(): void
    {
        $this->actingAs($this->user($this->staff, 'employee'));

        Livewire::test(CreateLeaveRequest::class)
            ->fillForm(['leave_type_id' => $this->type('11')->id, 'start_date' => '2026-09-17', 'end_date' => '2026-09-17', 'day_part' => 'full', 'reason' => 'ไข้'])
            ->call('create')
            ->assertHasNoFormErrors();

        $request = LeaveRequest::first();
        $this->assertSame($this->staff->id, $request->employee_id);
        $this->assertSame(1.0, $request->days);
        $this->assertSame('pending', $request->status);

        // พักร้อนพรุ่งนี้ → ผิดกติกาล่วงหน้า 7 วัน ต้องไม่ถูกบันทึก
        Livewire::test(CreateLeaveRequest::class)
            ->fillForm(['leave_type_id' => $this->type('06')->id, 'start_date' => '2026-09-19', 'end_date' => '2026-09-19', 'day_part' => 'full'])
            ->call('create');
        $this->assertSame(1, LeaveRequest::count());
    }

    public function test_manager_approves_from_the_list_and_pages_render(): void
    {
        $request = $this->leave('11', '2026-09-17', '2026-09-17');
        $this->actingAs($this->user($this->boss, 'manager'));

        // ทะเบียนอ่านอย่างเดียว — อนุมัติได้ที่หน้างานค้างเท่านั้น
        Livewire::test(ListLeaveRequests::class)->assertCanSeeTableRecords([$request])->assertTableActionHidden('approve', $request);
        Livewire::test(PendingWork::class)
            ->assertCanSeeTableRecords([$request])
            ->callTableAction('approve', $request);
        $this->get('/admin/pending-work?kind=ot')->assertOk()->assertSee('คีย์คำขอ OT');

        $this->assertTrue($request->fresh()->awaitsSecond());            // หัวหน้า = ลำดับ 1, รอฝ่ายบุคคล

        foreach (['requests/leave-requests', 'requests/leave-requests/create', 'requests/ot-requests', 'requests/ot-requests/create'] as $page) {
            $this->get("/admin/{$page}")->assertOk();
        }
        $this->get('/admin/rules/leave-types')->assertForbidden();

        $this->actingAs($this->user(null, 'super_admin'));
        foreach (['rules/leave-types', 'rules/leave-types/create', 'rules/leave-types/'.$this->type('06')->id.'/edit', 'daily-time/attendance-days'] as $page) {
            $this->get("/admin/{$page}")->assertOk();
        }
    }
}
