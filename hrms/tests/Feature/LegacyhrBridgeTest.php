<?php

namespace Tests\Feature;

use App\Filament\Pages\LegacyhrSync;
use App\Legacyhr\SyncRun;
use App\Models\AttendanceCycleSummary;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\DepartmentMove;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkScheduleDay;
use App\Services\ScanSheet;
use App\Support\HrRules;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class LegacyhrBridgeTest extends TestCase
{
    use RefreshDatabase;

    private Employee $staff;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 09:30:00');
        CarbonImmutable::setTestNow('2026-11-30 09:30:00');
        Storage::fake('local');
        config(['hr.hrscan_token' => 'secret']);
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);
        Shift::create(['code' => 'WC001', 'name' => 'ปกติ', 'start_time' => '08:00', 'end_time' => '17:00', 'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $department = Department::create(['code' => 'D003', 'name' => 'ต้นทุน', 'type' => 'office']);
        foreach (range(1, 25) as $i) {
            $employee = Employee::create(['employee_code' => (string) (60000 + $i), 'scan_pin' => (string) (60000 + $i), 'first_name' => "คน{$i}", 'department_id' => $department->id, 'start_date' => '2020-01-01']);
            $i === 1 && $this->staff = $employee;
        }
        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
    }

    private function sync(string $part, array $data, ?string $from = null, ?string $to = null, bool $dry = false): TestResponse
    {
        return $this->withToken('secret')->postJson('/api/legacyhr/sync', ['part' => $part, 'data' => $data, 'from' => $from, 'to' => $to, 'dry_run' => $dry]);
    }

    private function used(string $code, string $date, string $type, float $days = 1, string $note = ''): array
    {
        return compact('code', 'date', 'type', 'days', 'note');
    }

    private function doc(array $overrides = []): array
    {
        return $overrides + ['doc' => 'L1', 'code' => '60001', 'type' => 'ลาพักร้อน', 'start' => '2026-11-10', 'end' => '2026-11-10', 'start_time' => '08:00', 'end_time' => '17:00', 'status' => '02', 'note' => ''];
    }

    public function test_token_and_switch(): void
    {
        $this->postJson('/api/legacyhr/sync', ['part' => 'scans', 'data' => []])->assertStatus(401);
        $this->withToken('wrong')->getJson('/api/legacyhr/status')->assertStatus(401);
        $this->withToken('secret')->getJson('/api/legacyhr/status')->assertOk()->assertJson(['enabled' => true, 'last_scan' => null]);

        // สวิตช์ปิด = ไม่รับอะไรอีก
        app(HrRules::class)->save(['legacyhr_sync' => false]);
        $this->withToken('secret')->getJson('/api/legacyhr/status')->assertJson(['enabled' => false]);
        $this->sync('scans', [['pin' => '60001', 'at' => '2026-11-30 07:55:00', 'device' => 'office']])->assertStatus(423);
        $this->assertSame(0, AttendancePunch::count());
        config(['hr.hrscan_token' => null]);
        $this->withToken('secret')->getJson('/api/legacyhr/status')->assertStatus(503);
    }

    public function test_scans_are_idempotent_and_match_earlier_excel_import(): void
    {
        AttendancePunch::create(['source' => 'legacyhr', 'device_sn' => 'HS-office', 'pin' => '60001', 'punched_at' => '2026-11-30 07:55:00']);
        $rows = [['pin' => '60001', 'at' => '2026-11-30 07:55:00', 'device' => 'office'], ['pin' => '60002', 'at' => '2026-11-30 08:10:00', 'device' => ''], ['pin' => '99999', 'at' => '2026-11-30 08:11:00', 'device' => 'x']];
        $this->sync('scans', $rows, '2026-11-30', '2026-11-30')->assertOk()->assertJsonPath('counts.inserted', 2);
        $this->sync('scans', $rows, '2026-11-30', '2026-11-30')->assertJsonPath('counts.inserted', 0);
        $this->assertSame('HS-unknown', AttendancePunch::where('pin', '60002')->value('device_sn'));
        $this->assertStringContainsString('99999', SyncRun::first()->message);
        $this->withToken('secret')->getJson('/api/legacyhr/status')->assertJson(['last_scan' => '2026-11-30']);
        $this->sync('scans', [['pin' => '60003', 'at' => '2026-11-30 08:12:00', 'device' => 'a']], dry: true)->assertOk()->assertJsonPath('counts.inserted', 1);
        $this->assertSame(0, AttendancePunch::where('pin', '60003')->count());
    }

    public function test_leaves_come_from_used_days_plus_documents(): void
    {
        $vacation = LeaveType::where('code', '06')->value('id');
        $make = fn (string $date) => tap(LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $vacation, 'start_date' => $date, 'end_date' => $date, 'day_part' => 'full', 'days' => 1]), fn ($l) => $l->forceFill(['status' => 'approved', 'source' => 'legacyhr'])->saveQuietly());
        $legacy = $make('2026-11-10');      // นำเข้าไว้เดิม ยังมีใน LegacyHR
        $stale = $make('2026-03-02');       // นำเข้าไว้เดิม ไม่มีใน LegacyHR แล้ว
        $own = LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $vacation, 'start_date' => '2026-12-20', 'end_date' => '2026-12-20', 'day_part' => 'full', 'days' => 1]);

        // ใบที่ LegacyHR เป็นเจ้าของ แก้ในระบบนี้ไม่ได้แม้ยังรออนุมัติ — ใบที่ยื่นในระบบนี้แก้ได้ตามเดิม
        $hr = tap(User::factory()->create())->assignRole('hr');
        $this->assertSame([false, true], [$hr->can('update', $make('2026-12-21')->forceFill(['status' => 'pending'])), $hr->can('update', $own->fresh())]);
        LeaveRequest::whereDate('start_date', '2026-12-21')->delete();

        $days = [
            $this->used('60001', '2026-11-10', 'ลาพักร้อน'),
            $this->used('60002', '2026-11-13', 'ลาป่วยไม่มีใบรับรองแพทย์', 1, 'ไข้'), $this->used('60002', '2026-11-14', 'ลาป่วยไม่มีใบรับรองแพทย์', 1, 'ไข้'),
            $this->used('60003', '2026-11-10', 'ลากิจฉุกเฉิน (ใช้โควต้าร่วมกับลากิจได้รับค่าจ้าง)', 0.5),
            $this->used('60004', '2026-11-10', 'ลากิจได้รับค่าจ้าง (ใช้โควต้าร่วมกับลากิจฉุกเฉิน)', 0.25),
            $this->used('60004', '2026-11-11', 'ขาดงาน'), $this->used('60004', '2026-11-12', 'ลาพักร้อน', 0),
        ];
        $docs = [
            $this->doc(['doc' => 'L3', 'code' => '60003', 'type' => 'ลากิจฉุกเฉิน', 'start_time' => '13:00']),                          // ครึ่งบ่าย
            $this->doc(['doc' => 'L5', 'code' => '60005', 'start' => '2026-12-04', 'end' => '2026-12-07', 'status' => '01']),           // รออนุมัติ ศ.–จ. ข้ามอาทิตย์
            $this->doc(['doc' => 'L6', 'code' => '60006', 'status' => '03']),
            $this->doc(['doc' => 'L7', 'code' => '60007', 'start' => '2026-12-10', 'end' => '2026-12-10', 'start_time' => '15:00']),      // อนุมัติแล้วล่วงหน้า 2 ชม.
            $this->doc(['doc' => 'L8', 'code' => '60008', 'start' => '2026-11-03', 'end' => '2026-11-03']),                               // อนุมัติแต่ไม่ได้ใช้จริง (อดีต)
        ];
        $run = fn ($days, $docs) => $this->sync('leaves', ['days' => $days, 'docs' => $docs], '2026-01-01', '2026-12-31');
        $run($days, $docs)->assertOk()->assertJson(['counts' => ['created' => 6, 'unchanged' => 1, 'removed' => 1, 'pending' => 1]]);

        $of = fn (string $code) => LeaveRequest::whereRelation('employee', 'employee_code', $code)->where('source', 'legacyhr')->get();
        $this->assertSame([$legacy->id], $of('60001')->pluck('id')->all());      // ใบเดิมถูกรับช่วงต่อ ไม่สร้างซ้ำ
        $this->assertModelMissing($stale);
        $this->assertCount(1, Storage::disk('local')->files());                 // สำรองก่อนลบ
        $this->assertModelExists($own);                                         // ใบที่ยื่นในระบบนี้ไม่ถูกแตะ
        $this->assertSame([2.0, '2026-11-13', '2026-11-14'], [(float) $of('60002')[0]->days, $of('60002')[0]->start_date->toDateString(), $of('60002')[0]->end_date->toDateString()]);
        $this->assertSame(['pm', 'hour', 0.25], [$of('60003')[0]->day_part, $of('60004')->sole()->day_part, (float) $of('60004')->sole()->days]);
        $this->assertSame(['pending', 3.0], [$of('60005')->sole()->status, (float) $of('60005')->sole()->days]);
        $this->assertSame(['rejected', 'approved', 'hour', 0.25], [$of('60006')->sole()->status, $of('60007')->sole()->status, $of('60007')->sole()->day_part, (float) $of('60007')->sole()->days]);
        $this->assertTrue($of('60008')->isEmpty());

        // รออนุมัติจาก LegacyHR: ดูอย่างเดียวจนกว่าจะปิดเส้นดึง
        $waiting = $of('60005')->sole();
        $this->assertFalse($waiting->canBeDecidedBy($this->hr));
        $this->assertSame([$own->id], LeaveRequest::awaiting($this->hr)->pluck('id')->all());

        // รันซ้ำ = ไม่เปลี่ยนอะไร
        $run($days, $docs)->assertJson(['counts' => ['created' => 0, 'updated' => 0, 'unchanged' => 7, 'removed' => 0]]);

        // วันลาต่อยาวขึ้น + ใบรออนุมัติอนุมัติแล้วเข้ารายงาน + คนที่ 3 ถูกยกเลิก
        $days[] = $this->used('60002', '2026-11-15', 'ลาป่วยไม่มีใบรับรองแพทย์', 1, 'ไข้');
        array_push($days, $this->used('60005', '2026-12-04', 'ลาพักร้อน'), $this->used('60005', '2026-12-05', 'ลาพักร้อน'));
        unset($days[3], $docs[0]);
        $docs[1]['status'] = '02';
        $run(array_values($days), array_values($docs))->assertJson(['counts' => ['created' => 1, 'updated' => 1, 'removed' => 2, 'pending' => 0]]);
        $this->assertSame([3.0, 'approved', 2.0], [(float) $of('60002')->sole()->days, $of('60005')->sole()->status, (float) $of('60005')->sole()->days]);

        // ข้อมูลไม่ครบ → ไม่แตะของเดิม
        $run([$days[0]], [])->assertStatus(422);
        $this->assertCount(1, $of('60002'));

        app(HrRules::class)->save(['legacyhr_sync' => false]);
        $waiting = $of('60005')->sole()->forceFill(['status' => 'pending']);
        $this->assertTrue($waiting->canBeDecidedBy($this->hr));
    }

    public function test_schedule_drives_timetable_and_attendance(): void
    {
        $people = collect(range(1, 25))->map(fn ($i) => ['code' => (string) (60000 + $i), 'days' => ['2026-11-27' => $i === 1 ? '03:WC001' : '00:WC001', '2026-11-29' => $i === 2 ? '00:WC001' : '03:WC001']])->all();
        $this->sync('schedule', $people, '2026-11-01', '2026-11-30')->assertOk()->assertJson(['counts' => ['people' => 25, 'days' => 50, 'off' => 25]]);
        $this->sync('schedule', $people, '2026-11-01', '2026-11-30')->assertOk();
        $this->assertSame(50, WorkScheduleDay::count());
        $this->sync('schedule', array_slice($people, 0, 3))->assertStatus(422);

        // ศุกร์ = วันหยุดของคนที่ 1, อาทิตย์ = วันทำงานของคนที่ 2
        $this->sync('scans', [['pin' => '60003', 'at' => '2026-11-27 07:50:00', 'device' => 'a'], ['pin' => '60003', 'at' => '2026-11-27 17:00:00', 'device' => 'a'], ['pin' => '60002', 'at' => '2026-11-29 07:50:00', 'device' => 'a'], ['pin' => '60002', 'at' => '2026-11-29 17:01:00', 'device' => 'a']]);
        $sheet = app(ScanSheet::class)->rows($this->hr, CarbonImmutable::parse('2026-11-27'), CarbonImmutable::parse('2026-11-29'))->keyBy(fn ($row) => $row['employee']->employee_code);
        $this->assertSame('off', $sheet['60001']['days']['2026-11-27']['status']);
        $this->assertSame('ok', $sheet['60002']['days']['2026-11-29']['status']);
        $this->assertSame('off', $sheet['60003']['days']['2026-11-29']['status']);

        $this->sync('finish', [], '2026-11-27', '2026-11-29')->assertOk();
        $day = fn (string $code, string $date) => AttendanceDay::whereRelation('employee', 'employee_code', $code)->whereDate('work_date', $date)->sole()->day_type;
        $this->assertSame(['weekly_off', 'workday'], [$day('60001', '2026-11-27'), $day('60002', '2026-11-29')]);
    }

    public function test_employees_holidays_and_cycle(): void
    {
        $people = collect(range(1, 25))->map(fn ($i) => ['code' => (string) (60000 + $i), 'name' => "คน{$i}", 'nickname' => '', 'dept' => 'D003: ต้นทุน', 'type' => 'รายเดือน', 'position' => '', 'active' => $i !== 25])->push(['code' => '70001', 'name' => 'ใหม่ มาก', 'nickname' => 'หม', 'dept' => 'D050: ฝ่ายก่อสร้างโครงการ ใหม่', 'type' => 'พนักงานเหมาจ่าย', 'position' => 'โฟร์แมน', 'active' => true]);
        $people = $people->map(fn ($row) => $row['code'] === '60002' ? ['dept' => 'D050: ฝ่ายก่อสร้างโครงการ ใหม่'] + $row : $row)->all();
        $this->sync('employees', $people)->assertOk()->assertJson(['counts' => ['created' => 1, 'moved' => 1, 'resigned' => 1]]);
        $new = Employee::where('employee_code', '70001')->sole();
        $this->assertSame(['ใหม่', 'probation', '70001', 'D050'], [$new->first_name, $new->status, $new->scan_pin, $new->department->code]);
        $this->assertSame('resigned', Employee::where('employee_code', '60025')->value('status'));
        // การย้ายที่มาจาก LegacyHR ถูกเก็บในประวัติการย้ายหน่วยงานด้วย
        $move = DepartmentMove::sole();
        $this->assertSame(['60002', 'legacyhr', 'D050'], [$move->employee->employee_code, $move->source, $move->to->code]);
        $this->sync('employees', $people)->assertJson(['counts' => ['created' => 0, 'moved' => 0, 'resigned' => 0]]);
        $this->sync('employees', array_slice($people, 0, 5))->assertStatus(422);

        Holiday::create(['date' => '2026-04-13', 'name' => 'สงกรานต์', 'type' => 'public']);
        $this->sync('holidays', [['date' => '2026-04-13', 'name' => 'x'], ['date' => '2026-12-31', 'name' => 'วันสิ้นปี']], '2026-01-01', '2026-12-31')->assertJson(['counts' => ['created' => 1]]);

        $rows = collect(range(1, 25))->map(fn ($i) => ['code' => (string) (60000 + $i), 'work_days' => 4, 'present_days' => 4, 'late_count' => 1, 'late_minutes' => $i, 'absent_days' => 0])->all();
        $this->sync('cycle', $rows, '2026-11-26', '2026-11-29')->assertOk();
        $this->assertEquals(['year' => 2026, 'month' => 12, 'late_minutes' => 1], AttendanceCycleSummary::where('employee_id', $this->staff->id)->sole()->only(['year', 'month', 'late_minutes']));
        $this->sync('cycle', $rows, '2026-11-20', '2026-11-29')->assertStatus(422);
    }

    public function test_status_page(): void
    {
        $this->sync('schedule', []);
        $this->actingAs($this->hr);
        Livewire::test(LegacyhrSync::class)->assertSee('ใบลา')->assertSee('น้อยผิดปกติ')->assertSee('ล้มเหลว');
        $this->assertTrue(LegacyhrSync::canAccess());
        app(HrRules::class)->save(['legacyhr_sync' => false]);
        $this->assertFalse(LegacyhrSync::canAccess());
    }
}
