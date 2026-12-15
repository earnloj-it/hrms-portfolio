<?php

namespace Tests\Feature;

use App\Filament\Resources\AttendancePunches\Pages\ListAttendancePunches;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** หน้าการสแกน (ข้อมูลดิบ): ดูทีละวัน หน่วยงานซ้าย หนึ่งแถวต่อคน เวลาสแกนทั้งวันในแถวเดียว */
class ScanLogTest extends TestCase
{
    use RefreshDatabase;

    private Department $office;

    private Department $project;

    private Employee $full;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
        CarbonImmutable::setTestNow('2026-12-03 10:00:00');
        $this->seed(RolePermissionSeeder::class);

        $this->office = Department::create(['code' => 'D003', 'name' => 'ฝ่ายต้นทุน', 'type' => 'office']);
        $this->project = Department::create(['code' => 'D018', 'name' => 'ฝ่ายก่อสร้างโครงการ โรงแรมเก่า', 'type' => 'project']);
        $exempt = Department::create(['code' => 'D001', 'name' => 'ฝ่ายบริหาร', 'type' => 'office', 'requires_scan' => false]);

        $this->full = Employee::create(['employee_code' => '60001', 'scan_pin' => '60001', 'prefix' => 'นาย', 'first_name' => 'ครบ', 'last_name' => 'สี่ครั้ง', 'nickname' => 'เอ', 'department_id' => $this->project->id]);
        Employee::create(['employee_code' => '60002', 'scan_pin' => '60002', 'first_name' => 'ลืม', 'last_name' => 'สแกนออก', 'department_id' => $this->project->id]);
        Employee::create(['employee_code' => '60003', 'scan_pin' => '60003', 'first_name' => 'หาย', 'last_name' => 'ทั้งวัน', 'department_id' => $this->project->id]);
        Employee::create(['employee_code' => '60004', 'scan_pin' => '60004', 'first_name' => 'ต้นทุน', 'last_name' => 'หนึ่ง', 'department_id' => $this->office->id]);
        Employee::create(['employee_code' => '51001', 'scan_pin' => '51001', 'first_name' => 'ผู้บริหาร', 'department_id' => $exempt->id]);
        Employee::create(['employee_code' => '60009', 'scan_pin' => '60009', 'first_name' => 'ยังไม่เริ่ม', 'department_id' => $this->project->id, 'start_date' => '2026-12-15']);

        foreach (['07:41:10', '12:03:00', '12:55:00', '17:18:00'] as $time) {
            $this->scan('60001', "2026-12-01 {$time}");
        }
        $this->scan('60002', '2026-12-01 07:58:00');
        $this->scan('60004', '2026-12-01 08:09:00');
        $this->scan('60004', '2026-12-01 17:05:00', ['source' => 'gps', 'device_sn' => null, 'flag_reason' => 'อยู่นอกพื้นที่']);
        $this->scan('999', '2026-12-01 08:30:00');
        $this->scan('60001', '2026-11-30 07:33:00');
    }

    private function scan(string $pin, string $at, array $extra = []): AttendancePunch
    {
        return AttendancePunch::create($extra + ['device_sn' => 'HS-store', 'pin' => $pin, 'punched_at' => $at, 'source' => 'finger']);
    }

    private function user(string $role, ?Employee $employee = null): User
    {
        $user = User::factory()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_opens_on_latest_day_with_one_row_per_person(): void
    {
        $this->actingAs($this->user('hr'));

        $page = Livewire::test(ListAttendancePunches::class)->assertOk()
            ->assertSet('date', '2026-12-01')                 // วันนี้ (3 ธ.ค.) ยังไม่มีสแกน → เปิดวันล่าสุดที่มี
            ->assertSeeInOrder(['60001', '07:41', '12:03', '12:55', '17:18'])
            ->assertSee('60002')->assertSee('07:58')->assertSee('60004')
            ->assertSee('PIN 999')->assertSee('ยังไม่ผูกกับพนักงาน')
            ->assertDontSee('07:33')                           // ของวันก่อน
            ->assertDontSee('60003');                          // ไม่มีสแกน — อยู่ในแท็บ "ไม่มีสแกน"

        $this->assertSame(['all' => 4, 'odd' => 2, 'none' => 1, 'gps' => 1, 'flagged' => 1], $page->instance()->tabCounts());
        $this->assertSame(['people' => 4, 'scans' => 8, 'missing' => 1], $page->instance()->summary());

        // ไม่มีสแกน: เฉพาะคนที่ต้องสแกนและเริ่มงานแล้ว (ไม่รวมฝ่ายบริหาร / คนที่ยังไม่เริ่มงาน)
        $page->set('tab', 'none')->assertSee('60003')->assertSee('ไม่มีสแกน')->assertDontSee('51001')->assertDontSee('60009')->assertDontSee('60001');
        $page->set('tab', 'odd')->assertSee('60002')->assertSee('PIN 999')->assertDontSee('60001');
        $page->set('tab', 'flagged')->assertSee('60004')->assertSee('อยู่นอกพื้นที่')->assertDontSee('60002');

        // เลื่อนวัน: แท็บที่เลือกค้างไว้ (ไล่ดูทีละวันได้) — วันที่ไม่มีรายการในแท็บนั้นบอกว่าไม่มี
        $page->set('date', '2026-11-30')->assertSet('tab', 'flagged')->assertSee('ไม่มีรายการในแท็บนี้')
            ->set('tab', 'all')->assertSee('07:33')->assertDontSee('07:41');
        $page->set('date', '2027-01-01')->assertSet('date', '2026-12-01');   // วันในอนาคต = กลับไปวันล่าสุด
    }

    public function test_same_scan_from_device_and_legacyhr_shows_once(): void
    {
        $this->actingAs($this->user('hr'));
        $this->scan('60003', '2026-12-01 07:58:00', ['source' => 'legacyhr', 'device_sn' => 'HS-office']);   // สำเนาจาก LegacyHR (เวลาเป็นนาที)
        $this->scan('60003', '2026-12-01 07:58:31', ['device_sn' => 'UDP3242400411']);
        $this->scan('60003', '2026-12-01 17:02:00', ['source' => 'legacyhr', 'device_sn' => 'HS-office']);   // มีแต่ใน LegacyHR — ยังแสดง

        $row = Livewire::test(ListAttendancePunches::class)->instance()->rows()->firstWhere('pin', '60003');
        $this->assertSame(['07:58:31', '17:02:00'], $row['punches']->map(fn ($p) => $p->punched_at->format('H:i:s'))->all());
    }

    public function test_department_rail_search_and_unlinked_pins(): void
    {
        $this->actingAs($this->user('hr'));

        $this->get('/admin/attendance-punches')->assertOk()
            ->assertSeeInOrder(['ทุกหน่วยงาน', 'สำนักงาน / ส่วนกลาง', 'ฝ่ายต้นทุน', 'โครงการก่อสร้าง', 'โรงแรมเก่า', 'PIN ยังไม่ผูกพนักงาน']);

        $page = Livewire::test(ListAttendancePunches::class)->call('pick', (string) $this->project->id)
            ->assertSee('สแกนแล้ว 2 คน · 5 ครั้ง · ไม่มีสแกน 1 คน')
            ->assertSee('60001')->assertSee('60002')->assertDontSee('60004')->assertDontSee('PIN 999');
        $this->assertSame(2, $page->instance()->groupCount((string) $this->project->id));

        $page->call('pick', 'unlinked')->assertSee('PIN 999')->assertDontSee('60001');
        // ค้นหา = ทุกหน่วยงานของวันนั้น รวมคนที่ไม่มีสแกน
        $page->set('q', 'ต้นทุน')->assertSee('60004')->assertDontSee('PIN 999');
        $page->set('q', 'เอ')->assertSee('60001');
        $page->set('q', '60003')->assertSee('หาย')->assertSee('ไม่มีสแกน');
        $page->call('clearSearch')->assertSet('department', 'unlinked')->assertSee('PIN 999');
        $page->call('pick', '424242')->assertSet('department', '');
    }

    public function test_limited_scope_user_sees_only_own_scans(): void
    {
        $this->actingAs($this->user('employee', $this->full));

        Livewire::test(ListAttendancePunches::class)->assertOk()
            ->assertSee('60001')->assertSee('07:41')
            ->assertDontSee('60002')->assertDontSee('60004')->assertDontSee('PIN 999')
            ->assertDontSee('ฝ่ายต้นทุน')->assertDontSee('PIN ยังไม่ผูกพนักงาน');
    }
}
