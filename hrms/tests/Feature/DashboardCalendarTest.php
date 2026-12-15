<?php

namespace Tests\Feature;

use App\Filament\Pages\LeaveCalendar;
use App\Filament\Widgets\MyDay;
use App\Filament\Widgets\TeamToday;
use App\Legacyhr\SyncRun;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceProcessor;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardCalendarTest extends TestCase
{
    use RefreshDatabase;

    private Employee $boss;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-18 10:00:00');
        CarbonImmutable::setTestNow('2026-09-18 10:00:00');
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);

        Shift::create(['code' => 'DAY', 'name' => 'กะปกติ', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $department = Department::create(['code' => 'D012', 'name' => 'ฝ่ายก่อสร้างโครงการ Alpha', 'type' => 'project']);
        $this->boss = Employee::create(['employee_code' => 'B1', 'scan_pin' => '1', 'first_name' => 'หัวหน้า', 'department_id' => $department->id, 'start_date' => '2015-01-01']);
        $this->staff = Employee::create(['employee_code' => 'S1', 'scan_pin' => '2', 'first_name' => 'ลูกทีม', 'manager_id' => $this->boss->id, 'department_id' => $department->id, 'start_date' => '2020-06-01']);
    }

    private function user(?Employee $employee, string $role): User
    {
        $user = User::factory()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_team_today_counts_people_per_department(): void
    {
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '1', 'punched_at' => '2026-09-18 07:50:00']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-18 08:30:00']);
        app(AttendanceProcessor::class)->processRange(CarbonImmutable::today(), CarbonImmutable::today());

        $this->actingAs($this->user($this->boss, 'manager'));
        $board = (new TeamToday)->board();
        $this->assertSame('live', $board['source']);
        $row = $board['departments']->first();

        $this->assertSame(['ontime' => 1, 'late' => 1, 'leave' => 0, 'absent' => 0, 'came' => 2, 'total' => 2],
            array_intersect_key($row, array_flip(['ontime', 'late', 'leave', 'absent', 'came', 'total'])));
        Livewire::test(TeamToday::class)->assertSee('D012')->assertSee('สาย 30 นาที')->assertSee('ไม่มีงานค้าง');

        // มีใบลารออนุมัติ → ขึ้นใน "ต้องทำต่อ"
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => LeaveType::where('code', '11')->value('id'),
            'start_date' => '2026-09-21', 'end_date' => '2026-09-22', 'day_part' => 'full', 'days' => 2]);
        Livewire::test(TeamToday::class)->assertSee('ใบลารออนุมัติ');

        // พนักงานทั่วไปไม่เห็น widget ทีม แต่เห็นของตัวเอง
        $this->actingAs($this->user($this->staff, 'employee'));
        $this->assertFalse(TeamToday::canView());
        $this->assertTrue(MyDay::canView());
    }

    public function test_dashboard_reads_scans_within_scope_and_says_when_it_is_stale(): void
    {
        $outsider = Employee::create(['employee_code' => 'Z1', 'scan_pin' => '3', 'first_name' => 'คนนอกทีม', 'start_date' => '2026-09-01']);
        foreach ([['1', '07:40'], ['2', '08:45']] as [$pin, $time]) {
            AttendancePunch::create(['source' => 'legacyhr', 'device_sn' => 'HS', 'pin' => $pin, 'punched_at' => "2026-09-17 {$time}:00"]);
        }
        // วันนี้ยังไม่มีสแกน → แสดงเมื่อวาน
        $this->actingAs($this->user(null, 'hr'));
        $board = (new TeamToday)->board();
        $this->assertSame(['legacyhr', false, '2026-09-17'], [$board['source'], $board['is_today'], $board['date']->toDateString()]);
        Livewire::test(TeamToday::class)->assertSee('วันนี้ยังไม่มีข้อมูลสแกน')->assertSee('17 กันยายน 2569');

        foreach ([['1', '07:40'], ['2', '08:45']] as [$pin, $time]) {
            AttendancePunch::create(['source' => 'legacyhr', 'device_sn' => 'HS', 'pin' => $pin, 'punched_at' => "2026-09-18 {$time}:00"]);
        }
        SyncRun::create(['part' => 'scans', 'ok' => true])->forceFill(['created_at' => '2026-09-18 09:25:00'])->save();
        $totals = (new TeamToday)->board()['totals'];
        $this->assertSame([2, 1, 1, 1, 3], [$totals['came'], $totals['ontime'], $totals['late'], $totals['absent'], $totals['expected']]);
        Livewire::test(TeamToday::class)
            ->assertSee('ดึงเมื่อ 09:25 น.')->assertSee('ต้องเข้างาน 3 คน')->assertSee('สาย 45 นาที')->assertSee('คนนอกทีม')
            ->assertSeeHtml("/admin/employees/{$this->staff->id}")->assertDontSee('วันนี้ยังไม่มีข้อมูลสแกน');

        // หัวหน้าเห็นเฉพาะทีม
        $this->actingAs($this->user($this->boss, 'manager'));
        $this->assertEqualsCanonicalizing(['S1', 'B1'], (new TeamToday)->board()['people']->pluck('code')->all());
        Livewire::test(TeamToday::class)->assertDontSee('คนนอกทีม');

        // เครื่องสแกนชี้เข้าระบบนี้แล้ว = ข้อมูลสด
        AttendancePunch::create(['source' => 'finger', 'device_sn' => 'T', 'pin' => '3', 'punched_at' => '2026-09-18 09:50:00']);
        $this->assertSame('live', (new TeamToday)->board()['source']);
        $this->assertNotNull($outsider);
    }

    public function test_live_office_scans_before_legacyhr_round_do_not_mark_site_staff_absent(): void
    {
        // เมื่อวาน: B1 สแกนเครื่องสำนักงานที่ดึงตรง, S1 มาทาง LegacyHR อย่างเดียว
        AttendancePunch::create(['source' => 'finger', 'device_sn' => 'OFFICE', 'pin' => '1', 'punched_at' => '2026-09-17 07:40:00']);
        AttendancePunch::create(['source' => 'legacyhr', 'device_sn' => 'HS', 'pin' => '2', 'punched_at' => '2026-09-17 07:45:00']);
        SyncRun::create(['part' => 'scans', 'ok' => true])->forceFill(['created_at' => '2026-09-17 09:25:00'])->save();
        // วันนี้ 09:00 เครื่องสำนักงานส่งมาแล้ว รอบ LegacyHR ยังไม่มา
        AttendancePunch::create(['source' => 'finger', 'device_sn' => 'OFFICE', 'pin' => '1', 'punched_at' => '2026-09-18 07:50:00'])
            ->forceFill(['created_at' => '2026-09-18 09:00:00'])->save();

        $this->actingAs($this->user(null, 'hr'));
        $board = (new TeamToday)->board();
        $this->assertSame(['live', true, '09:00'], [$board['source'], $board['is_today'], $board['as_of']->format('H:i')]);
        $this->assertSame([1, 0, 1], [$board['totals']['came'], $board['totals']['absent'], $board['totals']['notyet']]);
        Livewire::test(TeamToday::class)->assertSee('ณ 09:00 น.')->assertSee('LegacyHR ดึงเมื่อ 17/9 09:25 น.')
            ->assertSee('อีก 1 คนสแกนผ่าน LegacyHR');

        // รอบ LegacyHR มาแล้ว แต่ S1 ไม่มีสแกน = ไม่มีสแกนจริง
        AttendancePunch::create(['source' => 'legacyhr', 'device_sn' => 'HS', 'pin' => '1', 'punched_at' => '2026-09-18 07:50:00']);
        $totals = (new TeamToday)->board()['totals'];
        $this->assertSame([1, 1, 0], [$totals['came'], $totals['absent'], $totals['notyet']]);
    }

    public function test_d002_to_d008_show_as_one_office_row_on_top(): void
    {
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '1', 'punched_at' => '2026-09-18 07:55:00']);
        foreach (['D003' => '3', 'D008' => '4', 'D009' => '5'] as $code => $pin) {
            $department = Department::create(['code' => $code, 'name' => "ฝ่าย {$code}", 'type' => 'office']);
            Employee::create(['employee_code' => "E{$pin}", 'scan_pin' => $pin, 'first_name' => "คน {$code}", 'department_id' => $department->id, 'start_date' => '2020-01-01']);
            AttendancePunch::create(['device_sn' => 'T', 'pin' => $pin, 'punched_at' => '2026-09-18 07:50:00']);
        }

        $this->actingAs($this->user(null, 'hr'));
        $rows = (new TeamToday)->board()['departments'];
        $this->assertSame(['ออฟฟิศ', 'ฝ่าย D009', 'ฝ่ายก่อสร้างโครงการ Alpha'], $rows->pluck('name')->all());   // เรียงตามรหัส แสดงแค่ชื่อ
        $this->assertSame([2, 2], [$rows[0]['came'], $rows[0]['total']]);
    }

    public function test_my_day_shows_week_bars_quota_and_shortcuts(): void
    {
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-17 08:00:00']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '2', 'punched_at' => '2026-09-17 17:00:00']);
        app(AttendanceProcessor::class)->processRange(CarbonImmutable::parse('2026-09-17'), CarbonImmutable::today());

        $this->actingAs($this->user($this->staff, 'employee'));
        $widget = new MyDay;

        $this->assertCount(7, $widget->week());
        $this->assertSame('9:00', $widget->week()[1]['total']); // กะนี้ไม่มีช่วงพัก 08–17 = 9 ชม.
        $this->assertTrue($widget->leaveBalances()->contains(fn ($b) => $b['name'] === 'ลาพักร้อน' && $b['remaining'] === 8.0));
        $this->assertSame(['ลงเวลา', 'ยื่นใบลา', 'ขอ OT', 'ขอปรับเวลา'], array_column($widget->shortcuts(), 'label'));

        Livewire::test(MyDay::class)->assertSee('วันนี้')->assertSee('ลาพักร้อน')->assertSee('ยื่นใบลา');
        $this->get('/admin')->assertOk();

        // บัญชีที่ไม่ผูกพนักงาน (เช่น IT) ไม่มี widget นี้
        $this->actingAs($this->user(null, 'hr'));
        $this->assertFalse(MyDay::canView());
        $this->get('/admin')->assertOk();
    }

    public function test_leave_calendar_draws_bars_within_scope(): void
    {
        $sick = LeaveType::where('code', '11')->value('id');
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $sick, 'start_date' => '2026-09-21', 'end_date' => '2026-09-22', 'day_part' => 'full', 'days' => 2])
            ->forceFill(['status' => 'approved'])->save();
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $sick, 'start_date' => '2026-09-30', 'end_date' => '2026-10-01', 'day_part' => 'full', 'days' => 2]);

        $this->actingAs($this->user($this->boss, 'manager'));
        $page = new LeaveCalendar;
        $page->month = '2026-09';
        $bars = $page->groups()->first()->first()['bars'];

        // 21–22 ก.ย. ในเดือน 30 วัน: เริ่ม (21-1)/30, กว้าง 2/30 · ใบที่ข้ามเดือนถูกตัดที่สิ้นเดือน (30 ก.ย. = 1 ช่อง)
        $this->assertEqualsWithDelta(66.667, $bars[0]['left'], 0.01);
        $this->assertEqualsWithDelta(6.667, $bars[0]['width'], 0.01);
        $this->assertSame('pending', $bars[1]['status']);
        $this->assertEqualsWithDelta(3.333, $bars[1]['width'], 0.01);

        // มุมมองหลัก = ปฏิทินรายเดือน: ชื่อคนลาอยู่ในช่องวัน และกดไปหน้าพนักงานได้
        $weeks = $page->weeks();
        $this->assertSame('2026-08-31', $weeks->first()->first()['date']->toDateString());       // เริ่มที่วันจันทร์
        $day = fn (string $date) => $weeks->flatten(1)->first(fn (array $d) => $d['date']->toDateString() === $date);
        $this->assertSame(['ลูกทีม'], $day('2026-09-21')['entries']->pluck('name')->all());
        $this->assertSame('approved', $day('2026-09-22')['entries'][0]['status']);
        $this->assertTrue($day('2026-09-23')['entries']->isEmpty());
        $this->assertSame('pending', $day('2026-09-30')['entries'][0]['status']);
        $this->assertStringEndsWith("/admin/employees/{$this->staff->id}/leave", $day('2026-09-21')['entries'][0]['url']);

        Livewire::withQueryParams(['month' => '2026-09'])->test(LeaveCalendar::class)
            ->assertSee('กันยายน 2569')->assertSee('ลูกทีม')->assertSeeHtml('pb-month-chip is-pending')
            ->set('view_mode', 'bars')->assertSeeHtml('pb-cal-bar is-pending')
            ->set('month', '2026-10')->assertSee('ตุลาคม 2569');
        $this->get('/admin/leave-calendar')->assertOk();

        // คนนอกสายบังคับบัญชาไม่เห็นใบลาของคนอื่น
        $stranger = $this->user(Employee::create(['employee_code' => 'X1', 'first_name' => 'อื่น']), 'employee');
        $this->actingAs($stranger);
        $page = new LeaveCalendar;
        $page->month = '2026-09';
        $this->assertTrue($page->groups()->isEmpty());
    }

    public function test_leave_calendar_summary_filters_and_folding(): void
    {
        $sick = LeaveType::where('code', '11')->value('id');
        $other = LeaveType::where('id', '!=', $sick)->value('id');
        $elsewhere = Department::create(['code' => 'D099', 'name' => 'ฝ่ายอื่น', 'type' => 'office']);
        // วันศุกร์ 18 ก.ย. (วันนี้ของชุดทดสอบ): 7 คนลาพร้อมกัน — 6 คนในฝ่าย D012 + 1 คนฝ่ายอื่น (ลาอีกประเภท ครึ่งเช้า รออนุมัติ)
        foreach (range(1, 6) as $i) {
            $employee = Employee::create(['employee_code' => "T{$i}", 'first_name' => "คนที่{$i}", 'department_id' => $this->staff->department_id]);
            LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $sick, 'start_date' => '2026-09-18', 'end_date' => '2026-09-18', 'day_part' => 'full', 'days' => 1])
                ->forceFill(['status' => 'approved'])->save();
        }
        $outsider = Employee::create(['employee_code' => 'T7', 'first_name' => 'คนฝ่ายอื่น', 'department_id' => $elsewhere->id]);
        LeaveRequest::create(['employee_id' => $outsider->id, 'leave_type_id' => $other, 'start_date' => '2026-09-18', 'end_date' => '2026-09-18', 'day_part' => 'am', 'days' => 0.5]);

        $this->actingAs($this->user(null, 'hr'));
        $page = new LeaveCalendar;
        $page->month = '2026-09';
        $summary = $page->summary();
        $this->assertSame([7, 6.5, 1], [$summary['people'], $summary['days'], $summary['pending']]);
        $this->assertSame('คนฝ่ายอื่น', $summary['today'][0]['name']);                    // รออนุมัติขึ้นก่อน
        $this->assertSame(['2026-09-18'], $page->agenda()->map(fn (array $day) => $day['date']->toDateString())->all());

        $byDepartment = new LeaveCalendar;
        $byDepartment->month = '2026-09';
        $byDepartment->department = (string) $elsewhere->id;
        $this->assertSame(1, $byDepartment->summary()['people']);

        $byType = new LeaveCalendar;
        $byType->month = '2026-09';
        $byType->type = (string) $sick;
        $this->assertSame([6, 0], [$byType->summary()['people'], $byType->summary()['pending']]);

        // เกิน 5 คนในวันเดียว: ช่องวันโชว์ 4 คน ที่เหลือพับไว้ใต้ "อีก 3 คน" + มีลิงก์ไปรายชื่อรายวัน (จอแคบ)
        Livewire::withQueryParams(['month' => '2026-09'])->test(LeaveCalendar::class)
            ->assertSee('เดือนนี้ลา')->assertSee('อีก 3 คน')->assertSeeHtml('href="#lc-2026-09-18"')->assertSeeHtml('pb-month-jump is-pending')
            ->set('type', (string) $sick)->assertDontSee('คนฝ่ายอื่น')
            ->set('month', '2026-10')->assertSee('ตุลาคม 2569');
    }

    public function test_tables_use_thai_empty_state(): void
    {
        $this->actingAs($this->user(null, 'hr'));
        $this->get('/admin/organization/sites')->assertOk()->assertSee('ยังไม่มีรายการ');
    }
}
