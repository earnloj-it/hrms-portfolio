<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\HrNotification;
use App\Models\OtRequest;
use App\Models\PdpaConsent;
use App\Models\Position;
use App\Models\Shift;
use App\Models\Site;
use App\Services\AttendanceProcessor;
use App\Services\OtPayService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** OT พนักงานขับรถ: เช้าบันทึกจากสแกน (ข้อกำหนด 4.7) · เย็นฝ่ายจัดซื้อสั่ง PM ไซต์ที่สแกนครั้งสุดท้ายอนุมัติ (ผู้ใช้กำหนด 14 ธ.ค. 2569) */
class DriverOtTest extends TestCase
{
    use RefreshDatabase;

    private Employee $driver;

    private Employee $manager;

    private Employee $buyer;

    private Employee $pm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-09-18 10:00:00'); // ศุกร์
        CarbonImmutable::setTestNow(Carbon::now());
        config(['hr.liff_id' => 'x', 'hr.line_login_channel_id' => 'y', 'hr.rules.lunch_scan_required' => false]);
        $this->seed(RolePermissionSeeder::class);
        Shift::create(['code' => 'D', 'name' => 'ปกติ', 'start_time' => '08:00', 'end_time' => '17:00', 'break_start' => '12:00', 'break_end' => '13:00',
            'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);

        $make = function (string $code, array $extra = []) {
            $e = Employee::create($extra + ['employee_code' => $code, 'scan_pin' => $code, 'first_name' => "คน{$code}", 'start_date' => '2015-01-01']);
            $e->forceFill(['line_user_id' => 'U'.str_pad($code, 32, '0')])->save();
            PdpaConsent::record($e, $e->line_user_id);

            return $e;
        };
        $this->manager = $make('1');
        $this->pm = $make('2');
        $this->buyer = $make('3', ['department_id' => Department::create(['code' => 'PU', 'name' => 'ฝ่ายจัดซื้อ'])->id]);
        $this->driver = $make('4', ['manager_id' => $this->manager->id, 'position_id' => Position::create(['code' => 'DRV', 'name' => 'พนักงานขับรถ (รถเครน)'])->id]);
    }

    private function punch(string $date, string ...$times): void
    {
        foreach ($times as $t) {
            [$time, $sn] = array_pad(explode('@', $t), 2, 'HS-unknown');
            AttendancePunch::create(['device_sn' => $sn, 'pin' => '4', 'punched_at' => "{$date} {$time}:00"]);
        }
    }

    private function process(string $date): void
    {
        app(AttendanceProcessor::class)->processDay($this->driver->fresh(), CarbonImmutable::parse($date));
    }

    private function as(Employee $employee): static
    {
        return $this->withSession(['liff.line_user_id' => $employee->line_user_id, 'liff.seen_at' => now()->timestamp]);
    }

    public function test_morning_ot_from_scans_only(): void
    {
        $this->punch('2026-09-14', '06:44', '07:41', '17:02');        // ผ่านครบ
        $this->punch('2026-09-15', '06:51', '12:43', '17:00');        // D4 ไม่มีสแกนก่อน 08:00
        $this->punch('2026-09-16', '07:05', '07:50', '17:00');        // D3 สแกนแรกหลัง 07:00
        $this->punch('2026-09-17', '06:40', '07:30', '15:00');        // D5 ไม่สแกนเลิกงาน
        foreach (['2026-09-14', '2026-09-15', '2026-09-16', '2026-09-17'] as $d) {
            $this->process($d);
        }

        $ot = OtRequest::where('kind', OtRequest::DRIVER_AM)->sole();
        $this->assertSame(['2026-09-14', 'approved', 60], [$ot->work_date->toDateString(), $ot->status, $ot->actual_minutes]);
        $this->assertSame(0, HrNotification::count()); // ไม่มีการ์ดรออนุมัติ
        $this->process('2026-09-14');
        $this->assertSame(1, OtRequest::count()); // คำนวณซ้ำไม่สร้างซ้ำ

        // D2: ทำงานไม่ครบ 120 วัน → ลบใบเดิมเมื่อคำนวณใหม่
        $this->driver->update(['start_date' => '2026-06-01']);
        $this->process('2026-09-14');
        $this->assertSame(0, OtRequest::count());

        // เหมาจ่าย 40 บาท/วัน ไม่ใช่ตามชั่วโมง
        $this->driver->update(['start_date' => '2015-01-01']);
        $this->process('2026-09-14');
        $this->driver->salaries()->create(['effective_date' => '2020-01-01', 'base_salary' => 15000]);
        $this->assertSame(40.0, app(OtPayService::class)->compute($this->driver->fresh(), OtRequest::all(), CarbonImmutable::parse('2026-09-30'))['amount']);
    }

    public function test_purchasing_orders_evening_ot_and_last_scan_site_pm_approves(): void
    {
        $site = Site::create(['code' => 'D014', 'name' => 'Delta', 'type' => 'site']);
        Department::create(['code' => 'D014', 'name' => 'ฝ่ายก่อสร้างโครงการ Delta', 'type' => 'project', 'site_id' => $site->id, 'head_employee_id' => $this->pm->id]);
        // ไม่มีแถวเครื่องสแกน — HS-delta จับกับไซต์ Delta ด้วยชื่อ
        $this->travelTo('2026-09-18 15:00:00');

        // ฝ่ายจัดซื้อเห็นปุ่มและสั่งได้เฉพาะคนขับ (ไม่ใช่ลูกทีม) · คนอื่นสั่งให้คนขับไม่ได้
        $this->as($this->buyer)->get('/liff/approve?tab=ot')->assertOk()->assertSee('สั่ง OT พนักงานขับรถ');
        $ot = ['start_time' => '17:00', 'end_time' => '20:00', 'reason' => 'ส่งเหล็กไซต์ Delta'];
        $this->as($this->pm)->post('/liff/approve/ot', $ot + ['employee_id' => $this->driver->id])->assertSessionHasErrors('employee_id');
        $this->as($this->buyer)->post('/liff/approve/ot', $ot + ['employee_id' => $this->manager->id])->assertSessionHasErrors('employee_id');
        $this->as($this->buyer)->post('/liff/approve/ot', $ot + ['employee_id' => $this->driver->id])->assertSessionHas('ok');
        $request = OtRequest::sole();
        $this->assertSame(['consent', OtRequest::DRIVER_PM], [$request->status, $request->kind]);
        $this->assertSame([], HrNotification::where('employee_id', $this->manager->id)->pluck('code')->all()); // ไม่มีการ์ดถึงหัวหน้า

        // คนขับยินยอม → รออนุมัติ แต่ยังไม่มีใครอนุมัติได้จนสแกนออก
        $this->as($this->driver)->post("/liff/time/ot/{$request->id}/consent", ['agree' => 1])->assertSessionHas('ok');
        $this->assertSame('pending', $request->refresh()->status);
        $this->assertNull($request->stageFor($this->manager));
        $this->assertNull($request->stageFor($this->pm));

        // สแกนออก 19:40 ที่ไซต์ Delta → หลังเวลาสิ้นสุด 1 ชม. PM ไซต์ได้การ์ด หัวหน้าตามสายงานอนุมัติไม่ได้
        $this->punch('2026-09-18', '06:45', '07:40@HS-delta', '19:40@HS-delta');
        $this->travelTo('2026-09-18 20:30:00');
        $this->process('2026-09-18');
        $this->assertNull($request->refresh()->approver_employee_id); // ยังไม่ถึง 21:00
        $this->travelTo('2026-09-18 21:05:00');
        $this->process('2026-09-18');
        $this->assertSame($this->pm->id, $request->refresh()->approver_employee_id);
        $this->assertStringContainsString('สแกนออก 19:40 ที่ Delta', HrNotification::where('employee_id', $this->pm->id)->where('code', 'N47')->sole()->title);
        $this->assertSame([1, null], [$request->stageFor($this->pm), $request->stageFor($this->manager)]);
        $this->as($this->pm)->get('/liff/approve')->assertOk()->assertSee($this->driver->full_name)->assertSee('สั่งโดย')->assertSee('06:45 ถึง 19:40');

        $this->as($this->pm)->post("/liff/requests/ot/{$request->id}/decide", ['approve' => 1]);
        $this->assertSame('approved', $request->refresh()->status);
        $this->assertSame(160, $request->refresh()->actual_minutes); // 17:00–19:40
    }

    public function test_last_scan_not_at_a_site_goes_to_line_manager(): void
    {
        (new OtRequest(['employee_id' => $this->driver->id, 'work_date' => '2026-09-17', 'start_time' => '17:00', 'end_time' => '19:00', 'rate' => 1.5,
            'requested_minutes' => 120, 'kind' => OtRequest::DRIVER_PM, 'requested_by_employee_id' => $this->buyer->id]))->forceFill(['status' => 'pending'])->save();
        $this->punch('2026-09-17', '07:50@HS-store', '19:00@HS-store');   // เครื่องที่ยังไม่ผูกไซต์

        $this->process('2026-09-17');

        $this->assertSame($this->manager->id, OtRequest::sole()->approver_employee_id);
        $this->assertSame(1, OtRequest::sole()->stageFor($this->manager));
    }
}
