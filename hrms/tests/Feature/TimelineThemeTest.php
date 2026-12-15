<?php

namespace Tests\Feature;

use App\Filament\Pages\AttendanceTimeline;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceProcessor;
use App\Support\TimeBar;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Filament\Forms\Components\FileUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TimelineThemeTest extends TestCase
{
    use RefreshDatabase;

    private Shift $shift;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-18 10:00:00');
        CarbonImmutable::setTestNow('2026-09-18 10:00:00');
        $this->seed(RolePermissionSeeder::class);

        $this->shift = Shift::create(['code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $department = Department::create(['code' => 'D012', 'name' => 'ฝ่ายก่อสร้างโครงการ Alpha', 'type' => 'project']);
        $this->staff = Employee::create(['employee_code' => '65005', 'scan_pin' => '65005', 'first_name' => 'สมชาย', 'department_id' => $department->id]);
    }

    private function processed(string $date, string ...$punches): AttendanceDay
    {
        foreach ($punches as $at) {
            AttendancePunch::create(['device_sn' => 'T', 'pin' => '65005', 'punched_at' => "{$date} {$at}"]);
        }

        return app(AttendanceProcessor::class)->processDay($this->staff, CarbonImmutable::parse($date));
    }

    public function test_bar_positions_follow_the_06_to_20_axis(): void
    {
        $bar = TimeBar::for($this->processed('2026-09-16', '08:20:00', '17:00:00'), $this->shift);

        // กะ 08–17 บนแกน 14 ชม. = เริ่ม 14.29% กว้าง 64.29%
        $this->assertEqualsWithDelta(14.29, $bar['shift']['left'], 0.01);
        $this->assertEqualsWithDelta(64.29, $bar['shift']['width'], 0.01);

        $types = array_column($bar['segments'], 'type');
        $this->assertSame(['late', 'work'], $types);
        $this->assertEqualsWithDelta(14.29, $bar['segments'][0]['left'], 0.01);   // สาย: 08:00 → 08:20
        $this->assertEqualsWithDelta(2.38, $bar['segments'][0]['width'], 0.01);
        $this->assertStringContainsString('สาย 20 นาที', $bar['label']);
    }

    public function test_single_punch_open_day_and_no_record(): void
    {
        $this->assertSame(['single'], array_column(TimeBar::for($this->processed('2026-09-16', '07:55:00'), $this->shift)['segments'], 'type'));

        // วันนี้ สแกนเข้าแล้วยังไม่ออก → แท่ง "กำลังทำงาน" ยาวถึงตอนนี้ + เส้นเวลาปัจจุบัน
        $today = TimeBar::for($this->processed('2026-09-18', '07:50:00'), $this->shift, CarbonImmutable::now());
        $this->assertSame(['now'], array_column($today['segments'], 'type'));
        $this->assertEqualsWithDelta(28.57, $today['now'], 0.01); // 10:00

        $empty = TimeBar::for(null, $this->shift);
        $this->assertSame([], $empty['segments']);
        $this->assertNotNull($empty['shift']);
    }

    public function test_timetable_page_groups_by_department_and_respects_access(): void
    {
        $this->processed('2026-09-17', '08:20:00', '17:00:00');

        $hr = User::factory()->create();
        $hr->assignRole('hr');
        $this->actingAs($hr);

        $this->get('/admin/daily-time/attendance-timeline')->assertOk();
        Livewire::withQueryParams(['date' => '2026-09-17'])->test(AttendanceTimeline::class)
            ->assertSee('D012 ฝ่ายก่อสร้างโครงการ Alpha')
            ->assertSee('สมชาย')
            ->assertSee('08:20')->assertSee('20 นาที')->assertSeeHtml('pb-tt-st is-late')
            ->set('date', '2026-09-19')
            ->tap(fn ($page) => $this->assertSame('2026-09-18', $page->instance()->day()->toDateString())); // ไม่เลยวันนี้

        // ธีมถูกโหลด: โลโก้สำรอง + ไฟล์ CSS ของธีม
        $this->get('/admin')->assertOk()->assertSee('ACME HR')->assertSee('pb-theme');

        $staff = User::factory()->create(['employee_id' => $this->staff->id]);
        $staff->assignRole('employee');
        $this->actingAs($staff)->get('/admin/daily-time/attendance-timeline')->assertForbidden();
        $this->actingAs($staff)->get('/admin/check-in')->assertOk()->assertSee('เวลาของฉันวันนี้');
    }

    public function test_login_page_shows_brand_greeting(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('เข้าระบบด้วยรหัสพนักงานของคุณ');
    }

    public function test_pwa_manifest_and_head_tags(): void
    {
        $this->get('/manifest.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('start_url', '/admin/check-in')
            ->assertJsonPath('theme_color', '#0878A4');

        $this->get('/admin/login')->assertOk()->assertSee('rel="manifest"', false)->assertSee('theme-color', false);
    }

    public function test_file_upload_placeholder_is_thai(): void
    {
        $user = User::factory()->create(['employee_id' => $this->staff->id]);
        $user->assignRole('employee');

        // ข้อความถูกส่งให้ FilePond ผ่าน JSON (unicode ถูก escape) จึงตรวจที่ component แทน HTML
        $this->actingAs($user)->get('/admin/requests/leave-requests/create')->assertOk();
        $this->assertSame('แตะเพื่อเลือกไฟล์ หรือลากไฟล์มาวางที่นี่', FileUpload::make('x')->getPlaceholder());
    }
}
