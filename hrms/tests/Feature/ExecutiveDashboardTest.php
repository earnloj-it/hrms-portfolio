<?php

namespace Tests\Feature;

use App\Filament\Pages\Executive\SiteOvertime;
use App\Filament\Widgets\HrWorkToday;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\DepartmentMove;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\Position;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Services\ExecutiveStats;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExecutiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);
        $this->travelTo('2026-12-04 10:00');   // วันศุกร์
    }

    private function userFor(string $role): User
    {
        return tap(User::factory()->create())->assignRole($role);
    }

    public function test_stats_count_rates_bradford_and_skip_people_who_do_not_scan(): void
    {
        $site = Department::create(['code' => 'D019', 'name' => 'ไซต์']);
        $board = Department::create(['code' => 'D001', 'name' => 'ฝ่ายบริหาร', 'requires_scan' => false]);
        $worker = Employee::create(['employee_code' => '65001', 'first_name' => 'ก', 'department_id' => $site->id, 'start_date' => '2025-01-01']);
        $boss = Employee::create(['employee_code' => '60001', 'first_name' => 'ข', 'department_id' => $board->id, 'start_date' => '2020-01-01']);
        Employee::create(['employee_code' => '65002', 'first_name' => 'ค', 'department_id' => $site->id, 'start_date' => '2025-01-01', 'end_date' => '2026-11-15', 'status' => 'resigned']);
        $sick = LeaveType::where('code', '11')->value('id');
        $vacation = LeaveType::where('code', '06')->value('id');
        $day = fn (Employee $e, string $date, string $status, array $more = []) => AttendanceDay::create(['employee_id' => $e->id, 'work_date' => $date, 'status' => $status, 'day_type' => $status === 'off' ? 'off' : 'workday'] + $more);

        // จ. 23 – ศ. 27 พ.ย. + จ. 30 พ.ย. – พฤ. 3 ธ.ค.: ขาดศุกร์+จันทร์ (คั่นด้วยวันหยุด = ครั้งเดียว), ลาป่วยพุธ = อีกครั้ง, พักร้อนไม่นับ
        foreach (['2026-11-23' => 'present', '2026-11-24' => 'late', '2026-11-25' => 'present', '2026-11-26' => 'leave', '2026-11-27' => 'absent',
            '2026-11-28' => 'off', '2026-11-29' => 'off', '2026-11-30' => 'absent', '2026-12-01' => 'present', '2026-12-02' => 'leave', '2026-12-03' => 'late'] as $date => $status) {
            $day($worker, $date, $status, [
                'late_minutes' => $status === 'late' ? 20 : 0, 'ot_minutes' => $date === '2026-12-01' ? 120 : 0, 'worked_minutes' => in_array($status, ['present', 'late'], true) ? 480 : 0,
                'leave_type_id' => $status === 'leave' ? ($date === '2026-12-02' ? $sick : $vacation) : null,
            ]);
        }
        $day($boss, '2026-12-01', 'absent');   // ไม่ต้องสแกน → ไม่นับ

        $stats = app(ExecutiveStats::class);
        $s = $stats->summarize($stats->days(CarbonImmutable::parse('2026-11-23'), CarbonImmutable::parse('2026-12-03')));
        $this->assertSame([9, 5, 2, 3], [$s['expected'], $s['came'], $s['late'], $s['unplanned']]);
        $this->assertSame([55.6, 40.0, 33.3, 2.0], [$s['attendance'], $s['late_rate'], $s['unplanned_rate'], $s['ot_hours']]);

        $this->assertSame([['spells' => 2, 'days' => 3, 'score' => 12]], $stats->bradford()->map(fn ($r) => collect($r)->except('employee')->all())->all());
        $this->assertSame([2, 40, 0], collect($stats->lateRanking()[0])->only(['times', 'minutes', 'over'])->values()->all());   // เดือนละ 20 นาที ไม่เกินอนุโลม 30 นาที
        $this->assertSame(2, $stats->headcount(today()));
        $this->assertSame(40.0, $stats->turnover());   // ออก 1 ÷ เฉลี่ย (2 + 3) / 2
        $this->assertSame(['ok', 'warn', 'bad', 'none'], [ExecutiveStats::grade('unplanned', 3.0), ExecutiveStats::grade('unplanned', 3.1), ExecutiveStats::grade('unplanned', 5.1), ExecutiveStats::grade('turnover', null)]);
    }

    public function test_executive_sees_only_executive_pages_and_hr_sees_work_today(): void
    {
        $this->actingAs($this->userFor('executive'));
        foreach (['overview' => 'สรุปประเด็นสำคัญ', 'departments' => 'ความเร็วการอนุมัติรายผู้อนุมัติ', 'people' => 'Bradford Factor'] as $page => $text) {
            $this->get("/admin/executive/{$page}")->assertOk()->assertSee($text)->assertSee('ยังไม่เปิดใช้');
        }
        $this->assertFalse(HrWorkToday::canView());

        $employee = Employee::create(['employee_code' => '65001', 'first_name' => 'ก']);
        OtRequest::create(['employee_id' => $employee->id, 'work_date' => '2026-12-03', 'start_time' => '17:30', 'end_time' => '19:30', 'rate' => 1.5, 'requested_minutes' => 120]);   // เลย 16:30 ของวันทำ OT
        OtRequest::create(['employee_id' => $employee->id, 'work_date' => '2026-12-04', 'start_time' => '17:30', 'end_time' => '19:30', 'rate' => 1.5, 'requested_minutes' => 120]);
        $this->actingAs($this->userFor('hr_officer'));
        $this->assertSame(['over', 'today'], (new HrWorkToday)->queue()->pluck('state')->all());
        $this->get('/admin/executive/overview')->assertForbidden();
    }

    public function test_site_overtime_compares_foreman_scan_ot_with_adms_worker_ot_per_site(): void
    {
        Shift::create(['code' => 'D', 'name' => 'ปกติ', 'start_time' => '08:00', 'end_time' => '17:00', 'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $echo = Site::create(['code' => 'OZ', 'name' => 'The Echo', 'type' => 'site', 'adms_site' => 'Echo Signature']);
        $foxtrot = Site::create(['code' => 'AL', 'name' => 'Foxtrot', 'type' => 'site']);
        $atEcho = Department::create(['code' => 'D010', 'name' => 'โครงการ Echo', 'site_id' => $echo->id]);
        $atFoxtrot = Department::create(['code' => 'D011', 'name' => 'โครงการ Foxtrot', 'site_id' => $foxtrot->id]);
        $person = fn (string $code, string $position) => Employee::create([
            'employee_code' => $code, 'scan_pin' => $code, 'first_name' => $code, 'department_id' => $atEcho->id, 'start_date' => '2026-11-01',
            'position_id' => Position::firstOrCreate(['name' => $position])->id,
        ]);
        $foreman = $person('66001', 'โฟร์แมนโครงสร้าง');
        $person('66002', 'วิศวกรสนาม');   // ไม่ใช่โฟร์แมน — OT ไม่นับ
        DepartmentMove::create(['employee_id' => $foreman->id, 'from_department_id' => $atFoxtrot->id, 'to_department_id' => $atEcho->id, 'effective_date' => '2026-11-16']);
        $scan = fn (string $pin, string $date, string $out) => collect(['07:55', $out])
            ->each(fn (string $time) => AttendancePunch::create(['device_sn' => 'T', 'pin' => $pin, 'punched_at' => "{$date} {$time}:00"]));
        $scan('66001', '2026-11-10', '19:00');   // ก่อนย้าย → Foxtrot 2 ชม.
        $scan('66001', '2026-11-17', '18:30');   // หลังย้าย → The Echo 1.5 ชม.
        $scan('66002', '2026-11-17', '20:00');
        DB::table('adms_site_ot')->insert([
            ['month' => '2026-11', 'site' => 'Echo Signature', 'workers' => 100, 'ot_workers' => 60, 'ot_hours' => 300],
            ['month' => '2026-11', 'site' => 'Camp X', 'workers' => 10, 'ot_workers' => 5, 'ot_hours' => 20],
        ]);

        $this->actingAs($viewer = $this->userFor('executive'));
        $month = app(ExecutiveStats::class)->siteOvertime($viewer)['2026-11'];
        $pick = fn (string $site) => array_map(fn (string $key) => $month[$site][$key], ['unmapped', 'foremen', 'foreman_ot', 'workers', 'worker_ot']);
        $this->assertSame([false, 1, 1.5, 100, 300.0], $pick('The Echo'));
        $this->assertSame([false, 1, 2.0, 0, 0.0], $pick('Foxtrot'));
        $this->assertSame([true, 0, 0.0, 10, 20.0], $pick('Camp X (ADMS)'));

        $rows = (new SiteOvertime)->months()['2026-11']->keyBy('site');
        $this->assertSame([1.5, 3.0, 0.5], [$rows['The Echo']['foreman_avg'], $rows['The Echo']['worker_avg'], $rows['The Echo']['ratio']]);
        $this->assertSame([3.5, 320.0], [$rows['ทุกไซต์']['foreman_ot'], $rows['ทุกไซต์']['worker_ot']]);
        $this->get('/admin/executive/site-overtime')->assertOk()->assertSee('The Echo')->assertSee('ยังไม่จับคู่กับไซต์ในระบบนี้');
    }

    public function test_pull_adms_ot_replaces_month_and_keeps_old_data_when_adms_fails(): void
    {
        $this->artisan('hr:pull-adms-ot')->assertSuccessful();   // ยังไม่ตั้งค่า = ไม่เรียก ADMS
        config(['hr.adms_url' => 'https://adms.test', 'hr.adms_ot_token' => 'secret']);
        DB::table('adms_site_ot')->insert(['month' => '2026-12', 'site' => 'ไซต์ที่ปิดแล้ว', 'workers' => 1, 'ot_workers' => 1, 'ot_hours' => 1]);

        Http::fake(['adms.test/*' => Http::response(['ok' => true, 'sites' => [['site' => 'Echo Signature', 'workers' => 80, 'ot_workers' => 40, 'ot_hours' => 210.5]]])]);
        $this->artisan('hr:pull-adms-ot', ['--months' => 1])->assertSuccessful();
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer secret') && $request['month'] === '2026-12');
        $this->assertSame([['Echo Signature', 80, 40, 210.5]], DB::table('adms_site_ot')->get()->map(fn ($r) => [$r->site, (int) $r->workers, (int) $r->ot_workers, (float) $r->ot_hours])->all());

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['adms.test/*' => Http::response('error', 500)]);
        $this->artisan('hr:pull-adms-ot', ['--months' => 1])->assertFailed();
        $this->assertSame(1, DB::table('adms_site_ot')->count());
    }
}
