<?php

namespace Tests\Feature;

use App\Filament\Pages\CheckIn;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Filament\Resources\CheckinLocations\Pages\EditCheckinLocation;
use App\Models\CheckinLocation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDevice;
use App\Models\Shift;
use App\Models\Site;
use App\Models\User;
use App\Services\GpsCheckinService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class GpsCheckinTest extends TestCase
{
    use RefreshDatabase;

    // จุดอ้างอิง + พิกัดที่ห่างออกไป ~55 ม. (ใน) และ ~1.1 กม. (นอก)
    private const LAT = 7.8804000;

    private const LNG = 98.3923000;

    private Employee $staff;

    private CheckinLocation $location;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-18 07:55:00');
        CarbonImmutable::setTestNow('2026-09-18 07:55:00');
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);

        Shift::create(['code' => 'SITE', 'name' => 'ไซต์', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $site = Site::create(['code' => 'D012', 'name' => 'Alpha']);
        $this->location = CheckinLocation::create(['site_id' => $site->id, 'name' => 'หน้างาน Alpha', 'latitude' => self::LAT, 'longitude' => self::LNG, 'radius_m' => 150]);
        $this->staff = Employee::create(['employee_code' => '65005', 'scan_pin' => '65005', 'first_name' => 'ช่าง', 'site_id' => $site->id]);
    }

    private function service(): GpsCheckinService
    {
        return app(GpsCheckinService::class);
    }

    private function selfie(): UploadedFile
    {
        return UploadedFile::fake()->image('me.jpg', 200, 200);
    }

    private function checkIn(Employee $employee, float $lat, float $lng, float $accuracy = 15, ?string $token = 'phone-A', string $direction = 'in'): AttendancePunch
    {
        $device = $this->service()->resolveDevice($employee, $token, 'Mozilla/5.0 (Linux; Android 14; SM-A546E) Chrome/126.0');

        return $this->service()->checkIn($employee, $device, $direction, $lat, $lng, $accuracy, $this->selfie(), '1.2.3.4');
    }

    public function test_check_in_inside_radius_creates_gps_punch_and_updates_attendance(): void
    {
        $punch = $this->checkIn($this->staff, self::LAT + 0.0005, self::LNG);

        $this->assertSame('gps', $punch->source);
        $this->assertSame('2026-09-18 07:55:00', $punch->punched_at->format('Y-m-d H:i:s')); // เวลา server
        $this->assertSame($this->location->id, $punch->checkin_location_id);
        $this->assertEqualsWithDelta(55, $punch->distance_m, 3);
        $this->assertNull($punch->flag_reason);
        Storage::disk('local')->assertExists($punch->selfie_path);

        $day = AttendanceDay::where('employee_id', $this->staff->id)->first();
        $this->assertSame('pending', $day->status);
        $this->assertSame('07:55', $day->first_in->format('H:i'));
    }

    public function test_outside_radius_bad_accuracy_missing_selfie_and_double_tap_are_rejected(): void
    {
        $assertRejected = function (callable $attempt, string $expected) {
            try {
                $attempt();
                $this->fail('ควรถูกปฏิเสธ');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        };

        $assertRejected(fn () => $this->checkIn($this->staff, self::LAT + 0.01, self::LNG), 'อยู่นอกพื้นที่ลงเวลา');
        $assertRejected(fn () => $this->checkIn($this->staff, self::LAT, self::LNG, accuracy: 400), 'ไม่แม่นพอ');

        $device = $this->service()->resolveDevice($this->staff, 'phone-A', 'UA');
        $assertRejected(fn () => $this->service()->checkIn($this->staff, $device, 'in', self::LAT, self::LNG, 10, null, null), 'ถ่ายรูป');

        $this->assertSame(0, AttendancePunch::count());

        $this->checkIn($this->staff, self::LAT, self::LNG);
        $assertRejected(fn () => $this->checkIn($this->staff, self::LAT, self::LNG), 'ไม่ต้องกดซ้ำ');
        $this->assertSame(1, AttendancePunch::count());
    }

    public function test_only_permitted_locations_count(): void
    {
        $otherSite = Site::create(['code' => 'D013', 'name' => 'The Echo']);
        $echo = CheckinLocation::create(['site_id' => $otherSite->id, 'name' => 'หน้างาน Echo', 'latitude' => 7.95, 'longitude' => 98.35, 'radius_m' => 200]);

        try {
            $this->checkIn($this->staff, 7.95, 98.35);
            $this->fail('ไม่ควรลงเวลาที่ไซต์อื่นได้');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('อยู่นอกพื้นที่', $e->getMessage());
        }

        // ให้สิทธิ์รายคน → ลงได้
        $echo->employees()->attach($this->staff->id);
        $this->assertSame($echo->id, $this->checkIn($this->staff, 7.95, 98.35)->checkin_location_id);

        // จุดที่เปิดให้ทุกคน
        $hq = CheckinLocation::create(['name' => 'สำนักงานใหญ่', 'latitude' => 7.90, 'longitude' => 98.30, 'radius_m' => 100, 'allow_all_employees' => true]);
        $visitor = Employee::create(['employee_code' => '70001', 'scan_pin' => '70001', 'first_name' => 'คนนอกไซต์']);
        $this->assertSame($hq->id, $this->checkIn($visitor, 7.90, 98.30, token: 'phone-V')->checkin_location_id);
    }

    public function test_locations_opened_by_department_and_by_site(): void
    {
        $assertOutside = function (Employee $employee, string $token) {
            try {
                $this->checkIn($employee, 7.95, 98.35, token: $token);
                $this->fail('ไม่ควรลงเวลาได้');
            } catch (RuntimeException $e) {
                $this->assertMatchesRegularExpression('/อยู่นอกพื้นที่|ยังไม่มีจุดลงเวลา/', $e->getMessage());
            }
        };
        $yard = CheckinLocation::create(['name' => 'ลานจอดรถ', 'latitude' => 7.95, 'longitude' => 98.35, 'radius_m' => 200]);
        $transport = Department::create(['code' => 'TR', 'name' => 'ฝ่ายขนส่ง']);
        $drivers = Department::create(['code' => 'DRV', 'name' => 'แผนกพนักงานขับรถ', 'parent_id' => $transport->id]);
        $driver = Employee::create(['employee_code' => '70021', 'scan_pin' => '70021', 'first_name' => 'คนขับ', 'department_id' => $drivers->id]);
        $clerk = Employee::create(['employee_code' => '70022', 'scan_pin' => '70022', 'first_name' => 'ธุรการ', 'department_id' => Department::create(['code' => 'AC', 'name' => 'ฝ่ายบัญชี'])->id]);

        $assertOutside($driver, 'phone-D');

        // เปิดให้หน่วยงานแม่ → คนในหน่วยงานย่อยลงได้ คนต่างหน่วยงานลงไม่ได้
        $yard->departments()->attach($transport->id);
        $this->assertSame($yard->id, $this->checkIn($driver, 7.95, 98.35, token: 'phone-D')->checkin_location_id);
        $assertOutside($clerk, 'phone-C');

        // สิทธิ์ตามสังกัด ณ ตอนลงเวลา: ย้ายเข้าได้สิทธิ์ทันที ย้ายออกหมดสิทธิ์ทันที
        $clerk->update(['department_id' => $drivers->id]);
        $this->assertTrue(CheckinLocation::allowedFor($clerk)->whereKey($yard->id)->exists());
        $driver->update(['department_id' => null]);
        $this->assertFalse(CheckinLocation::allowedFor($driver)->whereKey($yard->id)->exists());

        // เปิดให้ไซต์งานอื่น (นอกจากไซต์เจ้าของจุด)
        $this->assertFalse(CheckinLocation::allowedFor($this->staff)->whereKey($yard->id)->exists());
        $yard->sites()->attach($this->staff->site_id);
        $this->assertSame($yard->id, $this->checkIn($this->staff, 7.95, 98.35)->checkin_location_id);
    }

    public function test_hr_sets_departments_and_sites_on_the_location_form(): void
    {
        $hr = User::factory()->create();
        $hr->assignRole('hr');
        $drivers = Department::create(['code' => 'DRV', 'name' => 'แผนกพนักงานขับรถ']);

        Livewire::actingAs($hr)->test(EditCheckinLocation::class, ['record' => $this->location->id])
            ->fillForm(['departments' => [$drivers->id], 'sites' => [Site::create(['code' => 'D013', 'name' => 'The Echo'])->id]])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(['แผนกพนักงานขับรถ'], $this->location->departments()->pluck('name')->all());
        $this->assertSame(['The Echo'], $this->location->sites()->pluck('name')->all());
        $this->get('/admin/scanners/checkin-locations')->assertOk()->assertSee('แผนกพนักงานขับรถ');
    }

    public function test_device_binding(): void
    {
        $first = $this->service()->resolveDevice($this->staff, 'phone-A', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari/604.1');
        $this->assertSame('approved', $first->status);         // เครื่องแรกอนุมัติอัตโนมัติ
        $this->assertSame('iPhone Safari', $first->label);

        $second = $this->service()->resolveDevice($this->staff, 'phone-B', 'UA');
        $this->assertSame('pending', $second->status);         // เปลี่ยนเครื่องต้องรอ HR
        try {
            $this->service()->checkIn($this->staff, $second, 'in', self::LAT, self::LNG, 10, $this->selfie(), null);
            $this->fail('เครื่องที่ยังไม่อนุมัติไม่ควรลงเวลาได้');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ยังไม่ได้รับอนุมัติ', $e->getMessage());
        }

        $second->approve();
        $this->assertSame('revoked', $first->fresh()->status); // 1 คน 1 เครื่อง

        // เครื่องของคนอื่นใช้ลงเวลาแทนกันไม่ได้
        $friend = Employee::create(['employee_code' => '65006', 'scan_pin' => '65006', 'first_name' => 'เพื่อน', 'site_id' => $this->staff->site_id]);
        $this->expectExceptionMessage('ผูกกับพนักงานคนอื่น');
        $this->service()->resolveDevice($friend, 'phone-B', 'UA');
    }

    public function test_suspicious_punches_are_flagged_not_blocked(): void
    {
        $this->assertStringContainsString('แม่นยำต่ำ', $this->checkIn($this->staff, self::LAT, self::LNG, accuracy: 120)->flag_reason);

        // 10 นาทีต่อมา โผล่อีกจุดห่าง ~60 กม. = เร็วเกินจริง
        $far = CheckinLocation::create(['name' => 'ไกล', 'latitude' => 8.42, 'longitude' => 98.39, 'radius_m' => 200, 'allow_all_employees' => true]);
        Carbon::setTestNow('2026-09-18 08:05:00');
        CarbonImmutable::setTestNow('2026-09-18 08:05:00');

        $punch = $this->checkIn($this->staff, 8.42, 98.39);
        $this->assertSame($far->id, $punch->checkin_location_id);
        $this->assertStringContainsString('ย้ายตำแหน่ง', $punch->flag_reason);
    }

    public function test_check_in_page_selfie_access_and_admin_pages(): void
    {
        $user = User::factory()->create(['employee_id' => $this->staff->id]);
        $user->assignRole('employee');
        $this->actingAs($user);

        // cookie ประจำเครื่องเดียวกันทุก request (เหมือนเบราว์เซอร์จริง)
        $this->withCookie(CheckIn::DEVICE_COOKIE, 'phone-token-1')->get('/admin/check-in')->assertOk()->assertSee('หน้างาน Alpha');

        Livewire::withCookie(CheckIn::DEVICE_COOKIE, 'phone-token-1')->test(CheckIn::class)
            ->set('selfie', $this->selfie())
            ->call('submit', 'in', self::LAT, self::LNG, 12.0)
            ->assertHasNoErrors();
        $punch = AttendancePunch::first();
        $this->assertSame('gps', $punch->source);
        $this->assertSame(1, EmployeeDevice::where('employee_id', $this->staff->id)->where('status', 'approved')->count());

        // ไม่มี selfie = ไม่บันทึก
        Carbon::setTestNow('2026-09-18 17:05:00');
        CarbonImmutable::setTestNow('2026-09-18 17:05:00');
        Livewire::withCookie(CheckIn::DEVICE_COOKIE, 'phone-token-1')->test(CheckIn::class)->call('submit', 'out', self::LAT, self::LNG, 12.0)->assertHasErrors('selfie');
        $this->assertSame(1, AttendancePunch::count());

        // รูป: เจ้าของดูได้, พนักงานคนอื่นดูไม่ได้, HR ดูได้
        $this->get(route('selfie.show', $punch))->assertOk();
        $stranger = User::factory()->create(['employee_id' => Employee::create(['employee_code' => 'X1', 'first_name' => 'อื่น'])->id]);
        $stranger->assignRole('employee');
        $this->actingAs($stranger)->get(route('selfie.show', $punch))->assertForbidden();
        $this->actingAs($stranger)->get('/admin/scanners/checkin-locations')->assertForbidden();

        $hr = User::factory()->create();
        $hr->assignRole('hr');
        $this->actingAs($hr);
        $this->get(route('selfie.show', $punch))->assertOk();
        foreach (['scanners/checkin-locations', 'scanners/checkin-locations/create', "scanners/checkin-locations/{$this->location->id}/edit", 'scanners/employee-devices', 'attendance-punches'] as $page) {
            $this->get("/admin/{$page}")->assertOk();
        }
        $this->get('/admin/check-in')->assertForbidden(); // บัญชีที่ไม่ผูกพนักงานลงเวลาไม่ได้

        // token ประจำเครื่องแก้จากเบราว์เซอร์ไม่ได้ (ไม่งั้นข้าม "1 คน 1 เครื่อง")
        $this->actingAs($user);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::withCookie(CheckIn::DEVICE_COOKIE, 'phone-token-1')->test(CheckIn::class)->set('deviceToken', 'phone-token-2');
    }
}
