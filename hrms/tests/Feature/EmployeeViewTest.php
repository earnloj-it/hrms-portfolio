<?php

namespace Tests\Feature;

use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Filament\Resources\Employees\RelationManagers\LeaveRequestsRelationManager;
use App\Filament\Resources\Employees\RelationManagers\WarningLettersRelationManager;
use App\Filament\Resources\Employees\Widgets\EmployeeLeaveStats;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\User;
use App\Models\WarningLetter;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** หน้าพนักงาน: ทุกคนหน้าเดียว (ดู EmployeeDirectoryTest), หน้าดูข้อมูล = สถิติการลา + ประวัติการลา + ประวัติใบเตือน */
class EmployeeViewTest extends TestCase
{
    use RefreshDatabase;

    private Employee $boss;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 10:00:00');
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);
        Shift::create(['code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);

        $this->boss = Employee::create(['employee_code' => 'B1', 'first_name' => 'หัวหน้า', 'start_date' => '2015-01-01']);
        $this->staff = Employee::create(['employee_code' => 'S1', 'first_name' => 'ลูกทีม', 'start_date' => '2020-06-01', 'manager_id' => $this->boss->id]);

        $sick = LeaveType::where('code', '03')->value('id');
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $sick, 'start_date' => '2026-03-02', 'end_date' => '2026-03-04', 'day_part' => 'full', 'days' => 3, 'reason' => 'ไข้หวัดใหญ่'])
            ->forceFill(['status' => 'approved'])->save();
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $sick, 'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'day_part' => 'am', 'days' => 0.5]);
        AttendanceDay::create(['employee_id' => $this->staff->id, 'work_date' => '2026-03-10', 'day_type' => 'workday', 'status' => 'late', 'late_minutes' => 130, 'punch_count' => 2]);
        WarningLetter::create(['employee_id' => $this->staff->id, 'year' => 2026, 'category' => 'late', 'sequence' => 1, 'status' => 'issued', 'issued_date' => '2026-04-01']);
        WarningLetter::create(['employee_id' => $this->staff->id, 'year' => 2026, 'category' => 'absence', 'subject' => 'ขาดงานไม่แจ้ง', 'status' => 'pending']);
    }

    private function user(?Employee $employee, string $role): User
    {
        $user = User::factory()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_employee_list_shows_everyone_on_one_page_and_rows_open_the_view_page(): void
    {
        for ($i = 1; $i <= 58; $i++) {
            Employee::create(['employee_code' => sprintf('E%03d', $i), 'first_name' => "คนที่{$i}"]);
        }
        $this->actingAs($this->user(null, 'hr'));

        Livewire::test(ListEmployees::class)->assertOk()
            ->assertSee('E001')->assertSee('E058')            // ไม่แบ่งหน้า — ทั้ง 60 คนอยู่หน้าเดียว
            ->assertSeeHtml("/admin/employees/{$this->boss->id}\"");
    }

    public function test_view_page_shows_leave_statistics_and_history_tabs(): void
    {
        $this->actingAs($this->user(null, 'hr'));
        // 6 หน้าย่อย: ข้อมูลพนักงาน / ตำแหน่งงาน / การลา / เวลาทำงาน / ใบเตือน / เงินเดือน (HR ทั่วไปไม่เห็นเงินเดือน)
        $base = "/admin/employees/{$this->staff->id}";
        $this->get($base)->assertOk()->assertSee('S1 ลูกทีม')->assertSee('ข้อมูลพนักงาน')
            ->assertSee('ตำแหน่งงาน')->assertSee('เวลาทำงาน')->assertSeeHtml("{$base}/leave")->assertSeeHtml("{$base}/warnings")
            ->assertDontSeeHtml("{$base}/pay")->assertDontSee('ผู้บังคับบัญชา')->assertDontSee('สถิติการลา');
        $this->get("{$base}/job")->assertOk()->assertSee('ผู้บังคับบัญชา')->assertSee('กลุ่มเพดาน OT')->assertDontSee('ชื่อเล่น');
        $this->get("{$base}/leave")->assertOk()->assertSee('สถิติการลา')->assertDontSee('สายสะสมปี');
        $this->get("{$base}/time")->assertOk()->assertSee('รอบ');
        $this->get("{$base}/warnings")->assertOk()->assertSee('สายสะสมปี 2569')->assertSee('ถึงเกณฑ์ใบเตือนครั้งที่ 1');
        $this->get("{$base}/pay")->assertForbidden();
        $this->get("{$base}/edit")->assertOk()->assertSee('ตำแหน่งงาน')->assertSee('ชื่อเล่น');

        // สถิติ: ลาป่วยมีใบรับรองแพทย์ สิทธิ์ 30 ใช้ 3 รอ 0.5 เหลือ 26.5 · สาย 130 นาที เกินอนุโลม 100 = ถึงเกณฑ์ครั้งที่ 1
        $stats = Livewire::test(EmployeeLeaveStats::class, ['record' => $this->staff])->assertOk()
            ->assertSee('ลาป่วยมีใบรับรองแพทย์')->assertSee('26.5');
        $row = $stats->instance()->leaveRows()->firstWhere('name', 'ลาป่วยมีใบรับรองแพทย์');
        $this->assertSame([30.0, 3.0, 0.5, 26.5], [$row['entitlement'], $row['used'], $row['pending'], $row['remaining']]);
        $stats->set('year', 2025)->assertDontSee('26.5');

        Livewire::test(LeaveRequestsRelationManager::class, ['ownerRecord' => $this->staff, 'pageClass' => ViewEmployee::class])
            ->assertOk()->assertCountTableRecords(2)->assertSee('ไข้หวัดใหญ่')->assertSee('ครึ่งเช้า');
        Livewire::test(WarningLettersRelationManager::class, ['ownerRecord' => $this->staff, 'pageClass' => ViewEmployee::class])
            ->assertOk()->assertCountTableRecords(2)->assertSee('มาสาย ครั้งที่ 1')->assertSee('ขาดงานไม่แจ้ง');
    }

    public function test_access_follows_data_scope_and_staff_only_see_their_issued_warnings(): void
    {
        // หัวหน้า: เปิดหน้าลูกทีมได้ เห็นประวัติการลา แต่ไม่เห็นแท็บใบเตือน
        $this->actingAs($this->user($this->boss, 'manager'));
        $this->get("/admin/employees/{$this->staff->id}/leave")->assertOk()->assertSee('สถิติการลา');
        $this->get("/admin/employees/{$this->staff->id}/warnings")->assertForbidden();
        $this->assertTrue(LeaveRequestsRelationManager::canViewForRecord($this->staff, ViewEmployee::class));
        $this->assertFalse(WarningLettersRelationManager::canViewForRecord($this->staff, ViewEmployee::class));

        // พนักงาน: เปิดได้เฉพาะของตัวเอง เห็นเฉพาะใบเตือนที่ออกแล้ว และเปิดหน้าของคนอื่นไม่ได้
        $this->actingAs($this->user($this->staff, 'employee'));
        $this->get("/admin/employees/{$this->staff->id}")->assertOk()->assertSee('ข้อมูลพนักงาน');
        $this->get("/admin/employees/{$this->staff->id}/warnings")->assertOk()->assertSee('สายสะสมปี 2569');
        $this->get("/admin/employees/{$this->staff->id}/time")->assertOk();
        $this->get("/admin/employees/{$this->staff->id}/pay")->assertForbidden();
        $this->assertTrue(WarningLettersRelationManager::canViewForRecord($this->staff, ViewEmployee::class));
        Livewire::test(WarningLettersRelationManager::class, ['ownerRecord' => $this->staff, 'pageClass' => ViewEmployee::class])
            ->assertCountTableRecords(1)->assertSee('มาสาย ครั้งที่ 1')->assertDontSee('ขาดงานไม่แจ้ง');
        $this->get("/admin/employees/{$this->boss->id}")->assertNotFound();
    }
}
