<?php

namespace Tests\Feature;

use App\Filament\Resources\EmployeeForms\Pages\ListEmployeeForms;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\HrNotifications\Pages\ListHrNotifications;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\Employee;
use App\Models\EmployeeForm;
use App\Models\HrNotification;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\PdpaConsent;
use App\Models\ScanCheck;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceProcessor;
use App\Services\Offboarding;
use App\Services\ScanRules;
use App\Support\ApprovalNotices;
use App\Support\ProfileNotices;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** แจ้งเตือน LINE ผ่าน n8n (ข้อกำหนด 7.2, 8) · กฎกรองสแกน S1–S6 (4.6) · แบบฟอร์มประวัติ (3.7) และลดหย่อนภาษี (17) ใน LINE */
class NotificationsAndFormsTest extends TestCase
{
    use RefreshDatabase;

    private Employee $director;

    private Employee $boss;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-06 20:00:00'); // พุธ — ปีที่ข้อกำหนด 4.6 มีผล
        config(['hr.liff_id' => 'x', 'hr.line_login_channel_id' => 'y']);
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);
        Shift::create([
            'code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true,
        ]);
        $make = fn (string $code, array $extra = []) => tap(Employee::create($extra + ['employee_code' => $code, 'scan_pin' => $code, 'first_name' => "คน{$code}", 'start_date' => '2015-01-01'])
            ->forceFill(['line_user_id' => 'U'.str_pad($code, 32, '0')]))->save();
        $this->director = $make('1');
        $this->boss = $make('2', ['manager_id' => $this->director->id]);
        $this->staff = $make('3', ['manager_id' => $this->boss->id, 'director_id' => $this->director->id]);
        foreach ([$this->director, $this->boss, $this->staff] as $employee) {
            PdpaConsent::record($employee, $employee->line_user_id);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function as(Employee $employee): static
    {
        return $this->withSession(['liff.line_user_id' => $employee->line_user_id, 'liff.seen_at' => now()->timestamp]);
    }

    private function leave(string $code): LeaveRequest
    {
        return LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => LeaveType::where('code', $code)->value('id'),
            'start_date' => '2027-01-20', 'end_date' => '2027-01-20', 'day_part' => 'full', 'days' => 1])->refresh();
    }

    public function test_approval_cards_results_and_reminders_with_escalation(): void
    {
        $vacation = $this->leave('06');                                          // พักร้อน: ลำดับ 2 = กรรมการ
        $this->assertSame([[$this->boss->id, 'N15', 'normal']], HrNotification::get()->map(fn ($n) => [$n->employee_id, $n->code, $n->level])->all());
        $this->leave('03');                                                      // ลาป่วยแจ้งผู้อนุมัติระดับด่วน
        $this->assertSame('urgent', HrNotification::latest('id')->value('level'));

        $vacation->decideAs($this->boss, true);
        $this->assertStringContainsString('ลำดับ 2', HrNotification::where('employee_id', $this->director->id)->sole()->title);
        $vacation->decideAs($this->director, true);
        $result = HrNotification::where('employee_id', $this->staff->id)->sole();
        $this->assertSame('N19', $result->code);
        $this->assertStringNotContainsString('ป่วย', HrNotification::where('employee_id', $this->staff->id)->value('body'));

        // ใบลาป่วยยังค้าง: 49 ชม. → เตือน 4 / 24 ชม. ผู้อนุมัติ, แจ้งพนักงานว่ายังค้าง, ยกระดับถึงผู้บังคับบัญชาถัดไป (ด่วน)
        HrNotification::query()->delete();
        $this->travel(49)->hours();
        ApprovalNotices::remind();
        ApprovalNotices::remind();                                               // แต่ละขั้นส่งครั้งเดียว
        $sent = HrNotification::orderBy('id')->get()->map(fn ($n) => [$n->employee_id, $n->code, $n->level])->all();
        $this->assertSame([
            [$this->boss->id, 'N17', 'normal'], [$this->boss->id, 'N17', 'normal'], [$this->staff->id, 'N17', 'normal'], [$this->director->id, 'N17', 'urgent'],
        ], $sent);
    }

    public function test_hr_head_approves_second_stage_in_line_and_leavers_are_cut_off(): void
    {
        $make = fn (string $code, string $role) => tap(tap(Employee::create(['employee_code' => $code, 'scan_pin' => $code, 'first_name' => "คน{$code}", 'start_date' => '2015-01-01'])
            ->forceFill(['line_user_id' => 'U'.str_pad($code, 32, '0')]))->save(), function (Employee $e) use ($role) {
                PdpaConsent::record($e, $e->line_user_id);
                User::factory()->create(['employee_id' => $e->id])->assignRole($role);
            });
        $head = $make('4', 'hr_manager');
        $officer = $make('5', 'hr_officer');

        // ลาป่วย: ลำดับ 2 = หัวหน้าฝ่ายบุคคล (ไม่ใช่กรรมการ, ไม่ใช่ HR Officer)
        $sick = $this->leave('03');
        $sick->decideAs($this->boss, true);
        $this->assertSame([$head->id], HrNotification::where('title', 'like', '%ลำดับ 2%')->pluck('employee_id')->all());
        $this->assertSame('/liff/hr', HrNotification::where('employee_id', $head->id)->sole()->buttons[0]['path']);
        $this->assertFalse($sick->isSecondApprover($officer->user));
        $this->assertTrue($sick->isSecondApprover($head->user));

        // ค้าง 25 ชม. → เตือนหัวหน้าฝ่ายบุคคล ไม่ใช่กรรมการ (เดิมส่งกรรมการเสมอ)
        HrNotification::query()->delete();
        $this->travel(25)->hours();
        ApprovalNotices::remind();
        $this->assertSame([$head->id, $head->id, $this->staff->id], HrNotification::orderBy('id')->pluck('employee_id')->all());

        // หน้า "งาน HR" ใน LINE: เห็นใบนี้ + ผู้อนุมัติลำดับ 1 · หน้า "อนุมัติ" ไม่ซ้ำ · คนอื่นเปิดไม่ได้
        $this->as($head)->get(route('liff.home'))->assertOk()->assertSee('งาน HR')->assertSee('รายการรอฝ่ายบุคคลอนุมัติ');
        $this->as($head)->get(route('liff.hr'))->assertOk()->assertSee('ลำดับ 1: คน2')->assertSee('คน3');
        $this->as($head)->get(route('liff.approve'))->assertDontSee('คน3');
        $this->as($officer)->get(route('liff.hr'))->assertForbidden();
        $this->as($this->boss)->get(route('liff.home'))->assertDontSee('งาน HR');
        $this->as($head)->post(route('liff.decide', ['leave', $sick->id]), ['approve' => 1])->assertRedirect();
        $this->assertSame('approved', $sick->fresh()->status);

        // ลาออก: บัญชีเว็บเข้าไม่ได้ทันที · การ์ดใบใหม่ข้ามหัวหน้าที่ลาออกไปชั้นถัดไป
        $panel = Filament::getDefaultPanel();
        $this->assertTrue($officer->user->canAccessPanel($panel));
        $officer->update(['status' => 'resigned']);
        $this->assertFalse($officer->user->fresh()->canAccessPanel($panel));
        $this->boss->update(['end_date' => today()->subDay()]);
        HrNotification::query()->delete();
        $this->leave('06');
        $this->assertSame([$this->director->id], HrNotification::pluck('employee_id')->all());
    }

    public function test_offboarding_runs_once_after_the_last_day(): void
    {
        Device::create(['sn' => 'DEV1', 'name' => 'สำนักงาน', 'is_active' => true]);
        Device::create(['sn' => 'OLD', 'name' => 'เลิกใช้', 'is_active' => false]);
        $user = User::factory()->create(['employee_id' => $this->boss->id]);
        $this->staff->update(['director_id' => $this->boss->id]);
        $own = LeaveRequest::create(['employee_id' => $this->boss->id, 'leave_type_id' => LeaveType::where('code', '06')->value('id'),
            'start_date' => '2027-01-20', 'end_date' => '2027-01-20', 'day_part' => 'full', 'days' => 1]);

        // วันสุดท้ายยังไม่ทำ (HR ยังแก้ทัน) · พ้นวันแล้วทำครั้งเดียว
        $this->boss->update(['status' => 'resigned', 'end_date' => today()]);
        $this->assertSame([], app(Offboarding::class)->run());
        $this->travel(1)->days();
        $this->assertCount(1, app(Offboarding::class)->run());
        $this->assertSame([], app(Offboarding::class)->run());

        $this->staff->refresh();
        $this->assertSame([$this->director->id, null], [$this->staff->manager_id, $this->staff->director_id]);   // ลูกน้องไปหัวหน้าชั้นถัดไป · ลำดับ 2 ไปฝ่ายบุคคล
        $this->assertSame('cancelled', $own->fresh()->status);
        $this->assertNull($this->boss->fresh()->line_user_id);
        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame(['DEV1' => 'DATA DELETE USERINFO PIN=2'], DeviceCommand::pluck('command', 'sn')->all());
    }

    public function test_card_tone_red_yellow_green(): void
    {
        $tone = fn (string $code, string $level, string $title = '') => (new HrNotification(compact('code', 'level', 'title')))->tone();
        $this->assertSame('red', $tone('N43', 'urgent'));
        $this->assertSame('red', $tone('N17', 'urgent', 'HR · ด่วน ใบลาค้างเกิน 48 ชม. อนุมัติแทนได้'));
        $this->assertSame('green', $tone('N00', 'urgent'));
        $this->assertSame('yellow', $tone('N01', 'urgent'));
        $this->assertSame('green', $tone('N31', 'normal'));
        $this->assertSame('green', $tone('N19', 'normal', 'HR · ใบลาอนุมัติแล้ว'));
        $this->assertSame('yellow', $tone('N48', 'normal', 'HR · คำขอ OTไม่อนุมัติ — งานเสร็จแล้ว'));
        $this->assertSame('yellow', $tone('N44', 'normal'));
        $this->assertSame('yellow', $tone('N58', 'normal'));
    }

    public function test_queue_is_sent_to_n8n_and_clicks_are_recorded(): void
    {
        $this->leave('06');
        $this->assertSame(0, HrNotification::dispatchQueued());                // ยังไม่ตั้ง HR_NOTIFY_URL = เก็บในคิว
        $card = HrNotification::sole();
        $this->assertSame('queued', $card->status);

        config(['hr.notify_url' => 'https://n8n.test/hr-notify', 'hr.notify_token' => 'secret']);
        Http::fake(['n8n.test/*' => Http::response(['ok' => true])]);
        $this->assertSame(1, HrNotification::dispatchQueued());
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer secret')
            && $request['to'] === $this->boss->line_user_id && $request['code'] === 'N15' && $request['tone'] === 'yellow'
            && $request['buttons'][0]['url'] === "https://liff.line.me/x/n/{$card->id}?b=0");
        $this->assertNotNull($card->fresh()->sent_at);

        $this->as($this->staff)->get("/liff/n/{$card->id}?b=0")->assertNotFound();   // ไม่ใช่ข้อความของตัวเอง
        $this->as($this->boss)->get("/liff/n/{$card->id}?b=0")->assertRedirect(url('/liff/approve'));
        $this->assertNotNull($card->fresh()->clicked_at);

        // ช่วงทดสอบ: รหัสไม่อยู่ในรายชื่อ HR_NOTIFY_ONLY → ไม่ส่ง
        config(['hr.notify_only' => ['99999']]);
        $outside = HrNotification::send($this->boss, 'N17', 'ทดสอบ', 'ทดสอบ');
        $this->assertSame(0, HrNotification::dispatchQueued());
        $this->assertSame(['skipped', 'ไม่อยู่ในรายชื่อช่วงทดสอบ'], [$outside->fresh()->status, $outside->fresh()->error]);
        config(['hr.notify_only' => []]);

        // ส่งไม่สำเร็จ 3 ครั้ง → failed (ตัวเลขในระบบ) · ไม่ได้ผูก LINE → ไม่ส่ง
        config(['hr.notify_url' => 'https://down.test/hr-notify']);
        Http::fake(['down.test/*' => Http::response([], 500)]);
        $failing = HrNotification::send($this->boss, 'N17', 'ทดสอบ', 'ทดสอบ');
        $this->director->forceFill(['line_user_id' => null])->save();
        $unlinked = HrNotification::send($this->director, 'N17', 'ทดสอบ', 'ทดสอบ');
        foreach (range(1, 3) as $try) {
            HrNotification::dispatchQueued();
        }
        $this->assertSame(['failed', 3], [$failing->fresh()->status, $failing->fresh()->attempts]);
        $this->assertSame('skipped', $unlinked->fresh()->status);
    }

    public function test_scan_rules_s1_to_s6(): void
    {
        $date = CarbonImmutable::parse('2027-01-06');
        foreach (['07:58:00' => 15, '07:58:40' => 15, '10:42:00' => 15, '12:05:00' => 1, '19:05:00' => 15] as $time => $verify) {
            AttendancePunch::create(['device_sn' => 'T', 'pin' => '3', 'punched_at' => "2027-01-06 {$time}", 'verify_type' => $verify]);
        }
        tap(OtRequest::create(['employee_id' => $this->staff->id, 'work_date' => '2027-01-06', 'start_time' => '17:30', 'end_time' => '19:00', 'rate' => 1.5, 'requested_minutes' => 90]))
            ->forceFill(['status' => 'approved'])->saveQuietly();
        $processor = app(AttendanceProcessor::class);

        // S1: 07:58:40 ห่าง 07:58 ไม่ถึง 1 นาที = สแกนซ้ำ · S2: 10:42 ห่างทุกจุด > 60 นาที ไม่ใช้คำนวณระหว่างรอ · S3 สแกนพักครั้งเดียว · S5 มี OT และสแกนออกหลังเลิกกะ
        $day = $processor->processDay($this->staff, $date);
        $processor->processDay($this->staff, $date);                            // คำนวณซ้ำไม่ถามซ้ำ
        $this->assertSame([3, '07:58', '19:05', 90], [$day->punch_count, $day->first_in->format('H:i'), $day->last_out->format('H:i'), $day->ot_minutes]);
        $this->assertSame(['S2', 'S3', 'S5'], ScanCheck::orderBy('rule')->pluck('rule')->all());
        $this->assertSame(['N43', 'N44', 'N45'], HrNotification::where('employee_id', $this->staff->id)->orderBy('code')->pluck('code')->all());
        $this->assertSame('ทำ OT 1 ชม. 30 นาที เลิกเวลา 19:05 ตามเวลาสแกนออก', ScanCheck::where('rule', 'S5')->value('detail'));

        // ตอบด้วยปุ่มเดียว: S2 "ใช่" → ใช้คำนวณ · คนอื่นตอบแทนไม่ได้
        $s2 = ScanCheck::where('rule', 'S2')->sole();
        $this->as($this->boss)->get("/liff/scan/{$s2->id}/no")->assertRedirect(route('liff.home'));
        $this->assertSame('pending', $s2->fresh()->status);
        $this->as($this->staff)->get("/liff/scan/{$s2->id}/yes")->assertRedirect(route('liff.home'));
        $this->assertSame(4, AttendanceDay::where('employee_id', $this->staff->id)->sole()->punch_count);

        // S6: ไม่ตอบใน 24 ชม. → S3 หัวหน้างานยืนยันแทน · S5 แจ้งหัวหน้างาน
        $this->travel(25)->hours();
        $this->assertSame(2, app(ScanRules::class)->expire());
        $this->assertSame(['N44', 'N45'], HrNotification::where('employee_id', $this->boss->id)->whereIn('code', ['N44', 'N45'])->orderBy('code')->pluck('code')->all());
        $s3 = ScanCheck::where('rule', 'S3')->sole();
        $this->as($this->boss)->get("/liff/scan/{$s3->id}/yes");
        $this->assertSame(['yes', $this->boss->id], [$s3->fresh()->status, $s3->fresh()->answered_by_employee_id]);
    }

    public function test_2569_keeps_legacyhr_rules(): void
    {
        foreach (['08:00', '08:01:30', '10:42', '17:05'] as $time) {
            AttendancePunch::create(['device_sn' => 'T', 'pin' => '3', 'punched_at' => "2026-12-30 {$time}", 'verify_type' => 15]);
        }
        $day = app(AttendanceProcessor::class)->processDay($this->staff, CarbonImmutable::parse('2026-12-30'));

        $this->assertSame(4, $day->punch_count);                                // สแกนซ้ำ 1 นาที, ไม่กรอง S2
        $this->assertSame(0, ScanCheck::count());
    }

    public function test_profile_form_is_filled_in_line_and_verified_by_hr(): void
    {
        $this->staff->update(['last_name' => 'ทดสอบ']);
        $this->as($this->staff)->get('/liff/me')->assertSee(route('liff.profile'), false)->assertSee(route('liff.tax'), false);
        $this->as($this->staff)->get('/liff/me/profile')->assertOk()->assertSee('ยังไม่กรอก');
        $this->as($this->staff)->get('/liff/me/profile/personal')->assertOk()->assertSee('value="ทดสอบ"', false); // ค่าตั้งต้นจากทะเบียน

        $this->as($this->staff)->post('/liff/me/profile/personal', ['data' => [['hack' => 'x']], 'submit' => 1])->assertSessionHasErrors('data.0');
        $this->as($this->staff)->post('/liff/me/profile/personal', ['data' => [['first_name' => 'สมชาย', 'last_name' => 'ใจดี', 'gender' => 'male']], 'submit' => 1])
            ->assertRedirect(route('liff.profile'));
        $this->as($this->staff)->post('/liff/me/profile/family', ['data' => [['name' => 'สมหญิง ใจดี', 'relation' => 'คู่สมรส'], ['name' => '', 'relation' => ''], ['name' => 'ด.ช.สมปอง ใจดี', 'relation' => 'บุตร']]]);
        $this->assertSame(['submitted', 'draft'], EmployeeForm::orderBy('id')->pluck('status')->all());
        $this->assertCount(2, EmployeeForm::where('section', 'family')->sole()->data);                       // แถวว่างไม่เก็บ

        // หน้าตรวจของ HR: ค่าเริ่มต้นแสดงเฉพาะที่รอตรวจ · ฝ่ายเงินเดือนเห็นเฉพาะลดหย่อนภาษี (ข้อ 17.4) ไม่เห็นประวัติ
        $this->actingAs(tap(User::factory()->create())->assignRole('payroll'));
        Livewire::test(ListEmployeeForms::class)->assertOk()->assertDontSee('ข้อมูลส่วนตัว');
        $this->actingAs($hr = tap(User::factory()->create())->assignRole('hr'));
        Livewire::test(ListEmployeeForms::class)->assertOk()->assertSee(['คน3', 'ข้อมูลส่วนตัว', 'รอ HR ตรวจ'])->assertDontSee('ครอบครัว (');
        Livewire::test(ListHrNotifications::class)->assertOk();
        EmployeeForm::where('section', 'personal')->sole()->verify($hr);
        $this->assertSame(['สมชาย', 'ใจดี', 'male'], [$this->staff->fresh()->first_name, $this->staff->fresh()->last_name, $this->staff->fresh()->gender]);
    }

    public function test_tax_allowances_are_confirmed_yearly_and_carry_over(): void
    {
        EmployeeForm::create(['employee_id' => $this->staff->id, 'form' => 'profile', 'section' => 'family', 'data' => [['name' => 'ด.ญ.ใบเตย ใจดี', 'relation' => 'บุตร']]]);
        $this->as($this->staff)->get('/liff/tax/child')->assertOk()->assertSee('<option value="ด.ญ.ใบเตย ใจดี">', false); // ดึงชื่อจากข้อมูลครอบครัว
        $this->as($this->staff)->post('/liff/tax/child', ['data' => [['name' => 'ด.ญ.ใบเตย ใจดี', 'national_id' => '1100700000017', 'order' => '1']]])->assertRedirect(route('liff.tax'));
        $this->assertStringNotContainsString('1100700000017', DB::table('employee_forms')->where('section', 'child')->value('data')); // เข้ารหัสขณะจัดเก็บ

        $this->as($this->staff)->get('/liff/tax')->assertSee('ยืนยันข้อมูลลดหย่อนปี 2570');
        $this->as($this->staff)->post('/liff/tax-confirm')->assertRedirect(route('liff.tax'));
        $this->assertSame(['child' => 'submitted', 'personal' => 'submitted'], EmployeeForm::where('form', 'tax')->orderBy('section')->pluck('status', 'section')->all());
        $this->as($this->staff)->get('/liff/tax')->assertDontSee('<button>ยืนยันข้อมูลลดหย่อนปี', false);

        $this->travelTo('2028-01-03 09:00:00');                                // ปีใหม่: ข้อมูลปีก่อนเป็นค่าตั้งต้น ต้องยืนยันใหม่
        $this->as($this->staff)->get('/liff/tax')->assertSee('ยืนยันข้อมูลลดหย่อนปี 2571');
        $this->assertSame('draft', EmployeeForm::where(['form' => 'tax', 'year' => 2028, 'section' => 'child'])->value('status'));
    }

    public function test_amending_verified_profile_shows_hr_the_old_values_and_keeps_former_spouse(): void
    {
        $this->actingAs($hr = tap(User::factory()->create())->assignRole('hr_officer')); // R4 เป็นผู้อนุมัติ
        $this->as($this->staff)->post('/liff/me/profile/address', ['data' => [['phone' => '0811111111', 'current_address' => 'บ้านเดิม']], 'submit' => 1]);
        $this->as($this->staff)->post('/liff/me/profile/family', ['data' => [['name' => 'สมหญิง ใจดี', 'relation' => 'P04'], ['name' => 'สมศรี', 'relation' => 'P04']], 'submit' => 1])
            ->assertSessionHasErrors('data');                                                               // คู่สมรส 1 คนในช่วงเวลาเดียวกัน
        $this->as($this->staff)->post('/liff/me/profile/family', ['data' => [['name' => 'สมหญิง ใจดี', 'relation' => 'P04']], 'submit' => 1]);
        EmployeeForm::all()->each->verify($hr);

        $this->as($this->staff)->get('/liff/me/profile/address')->assertSee('คำขอแก้ไข');
        $this->as($this->staff)->post('/liff/me/profile/address', ['data' => [['phone' => '0899999999', 'current_address' => 'บ้านเดิม']], 'submit' => 1]);
        $this->as($this->staff)->post('/liff/me/profile/family', ['data' => [['name' => 'สมใจ รักดี', 'relation' => 'P04']], 'submit' => 1]);
        $address = EmployeeForm::where('section', 'address')->sole();
        $this->assertSame(['submitted', '0811111111', '0811111111'], [$address->status, $address->verified_data[0]['phone'], $this->staff->fresh()->phone]); // ยังไม่มีผลจนกว่า HR อนุมัติ

        Livewire::test(ListEmployeeForms::class)->assertSee('ขอแก้ไขข้อมูลที่ตรวจแล้ว')
            ->mountTableAction('show', $address)->assertMountedActionModalSeeHtml('<del style="color:#6b7280">0811111111</del> → 0899999999')->assertMountedActionModalDontSeeHtml('<del style="color:#6b7280">บ้านเดิม');

        EmployeeForm::all()->each->verify($hr);
        $this->assertSame('0899999999', $this->staff->fresh()->phone);
        $family = EmployeeForm::where('section', 'family')->sole();
        $this->assertSame([['name' => 'สมหญิง ใจดี', 'relation' => 'P04', 'until' => '2027-01-06']], $family->history);
        $this->assertStringNotContainsString('สมหญิง', DB::table('employee_forms')->where('section', 'family')->value('history')); // เข้ารหัส
        $family->verify($hr);                                                                               // ตรวจซ้ำ คู่สมรสไม่เปลี่ยน ไม่เพิ่มประวัติ
        $this->assertCount(1, $family->fresh()->history);
    }

    public function test_n57_reminds_incomplete_profiles_every_3_days_then_tells_boss_and_hr(): void
    {
        $this->boss->user()->save(tap(User::factory()->create())->assignRole('hr_officer'));                // boss = HR ด้วย
        $required = array_keys(array_filter(EmployeeForm::FORMS['profile'], fn ($def) => empty($def['optional'])));
        foreach ([$this->director, $this->boss] as $done) {
            foreach ($required as $section) {
                EmployeeForm::create(['employee_id' => $done->id, 'form' => 'profile', 'section' => $section, 'status' => 'submitted', 'data' => [['x' => '1']]]);
            }
        }
        EmployeeForm::create(['employee_id' => $this->staff->id, 'form' => 'profile', 'section' => 'personal', 'status' => 'verified', 'data' => []]);
        EmployeeForm::create(['employee_id' => $this->staff->id, 'form' => 'profile', 'section' => 'address', 'status' => 'returned', 'data' => []]);

        $this->travelTo('2026-12-20 09:00:00');
        $this->assertSame(0, ProfileNotices::incomplete());                                                 // ก่อนวันเปิดใช้ระบบ
        $this->travelTo('2027-01-04 09:00:00');
        $this->assertSame(1, ProfileNotices::incomplete());
        $note = HrNotification::sole();
        $this->assertSame([$this->staff->id, 'N57'], [$note->employee_id, $note->code]);
        $this->assertStringContainsString('ที่อยู่และการติดต่อ', $note->body);                                   // ส่งกลับ = ยังไม่ครบ
        $this->assertStringContainsString('ครบกำหนด 31/01/2570', $note->body);
        $this->assertStringNotContainsString('ข้อมูลส่วนตัว', $note->body);
        $this->assertStringNotContainsString('ใบอนุญาต', $note->body);                                       // หมวดไม่บังคับ

        $this->travelTo('2027-01-06 09:00:00');
        $this->assertSame(0, ProfileNotices::incomplete());                                                 // ยังไม่ครบ 3 วัน
        $this->travelTo('2027-01-07 09:00:00');
        $this->assertSame(1, ProfileNotices::incomplete());
        $this->assertSame(2, HrNotification::count());

        $this->travelTo('2027-02-02 09:00:00');                                                             // พ้นกำหนด: หัวหน้า (ซึ่งเป็น HR ด้วย) ได้ 2 ข้อความ
        ProfileNotices::incomplete();
        $this->assertSame(['HR · ลูกทีมยังกรอกประวัติไม่ครบ', 'HR · แบบฟอร์มประวัติพ้นกำหนด'], HrNotification::where('employee_id', $this->boss->id)->orderBy('id')->pluck('title')->all());
        $this->assertStringContainsString('1 คน: คน3', HrNotification::where('employee_id', $this->boss->id)->first()->body);
    }

    public function test_n58_warns_employee_and_hr_30_and_7_days_before_a_license_expires(): void
    {
        $this->boss->user()->save(tap(User::factory()->create())->assignRole('hr_officer'));
        EmployeeForm::create(['employee_id' => $this->staff->id, 'form' => 'profile', 'section' => 'license', 'data' => [
            ['kind' => 'ใบขับขี่', 'number' => '123', 'expire_date' => '2027-02-05'],                         // อีก 30 วัน
            ['kind' => 'จป.', 'expire_date' => '2027-06-01'],                                               // ยังไกล
            ['kind' => 'กว.', 'expire_date' => '2027-01-01'],                                               // หมดไปแล้ว
            ['kind' => 'ปั้นจั่น', 'expire_date' => 'ไม่มี'],
        ]]);
        $this->travelTo('2027-01-06 09:00:00');
        $this->assertSame(1, ProfileNotices::licenses());
        $this->assertSame(0, ProfileNotices::licenses());                                                   // ไม่ส่งซ้ำ
        $this->assertSame([$this->staff->id, $this->boss->id], HrNotification::where('code', 'N58')->orderBy('id')->pluck('employee_id')->all());
        $this->assertStringContainsString('ใบขับขี่ 123 หมดอายุ 05/02/2570 (อีก 30 วัน)', HrNotification::first()->body);
        $this->assertStringContainsString('คน3', HrNotification::where('employee_id', $this->boss->id)->value('body'));

        $this->travelTo('2027-01-29 09:00:00');                                                             // เหลือ 7 วัน เตือนอีกครั้ง
        $this->assertSame(1, ProfileNotices::licenses());
        $this->assertSame(4, HrNotification::count());
    }

    public function test_january_round_confirms_the_profile_together_with_tax(): void
    {
        $this->actingAs(tap(User::factory()->create())->assignRole('hr_officer'));
        EmployeeForm::create(['employee_id' => $this->staff->id, 'form' => 'profile', 'section' => 'personal', 'status' => 'verified', 'data' => [['first_name' => 'สมชาย']]]);
        $this->as($this->staff)->get('/liff/tax')->assertSee('แบบฟอร์มประวัติ</a>ยังถูกต้อง', false);
        $this->as($this->staff)->get('/liff/me/profile')->assertDontSee('ยืนยันว่าข้อมูลยังถูกต้องล่าสุด');
        $this->as($this->staff)->post('/liff/tax-confirm')->assertSessionHas('ok', 'ยืนยันข้อมูลลดหย่อนและข้อมูลประวัติปี 2570 แล้ว');
        $profile = EmployeeForm::where('form', 'profile')->sole();
        $this->assertSame(['verified', '2027-01-06'], [$profile->status, $profile->confirmed_at->toDateString()]); // ยืนยัน ไม่ใช่ส่งตรวจใหม่
        $this->as($this->staff)->get('/liff/me/profile')->assertSee('ยืนยันว่าข้อมูลยังถูกต้องล่าสุด 06/01/2570');
    }

    public function test_hr_attaches_scanned_paper_documents_to_the_employee_file(): void
    {
        Storage::fake('local');
        $this->actingAs(tap(User::factory()->create())->assignRole('hr_officer'));
        Livewire::test(EditEmployee::class, ['record' => $this->staff->id])
            ->fillForm(['documents' => [UploadedFile::fake()->create('ใบสมัคร.pdf', 10, 'application/pdf')]])->call('save')->assertHasNoFormErrors();
        $this->assertStringEndsWith('ใบสมัคร.pdf', $path = $this->staff->fresh()->documents[0]);
        Storage::disk('local')->assertExists($path);
    }
}
