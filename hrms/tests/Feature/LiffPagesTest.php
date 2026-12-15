<?php

namespace Tests\Feature;

use App\Filament\Pages\CheckIn;
use App\Filament\Resources\DocumentRequests\DocumentRequestResource;
use App\Filament\Resources\DocumentRequests\Pages\ListDocumentRequests;
use App\Filament\Resources\LoanRequests\Pages\ListLoanRequests;
use App\Http\Controllers\Liff\NewsController;
use App\Models\Announcement;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\CheckinLocation;
use App\Models\Device;
use App\Models\DocumentRequest;
use App\Models\Employee;
use App\Models\EmployeeForm;
use App\Models\Holiday;
use App\Models\HrNotification;
use App\Models\LeaveReason;
use App\Models\LeaveRelative;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\LoanRequest;
use App\Models\OtRequest;
use App\Models\Payslip;
use App\Models\PdpaConsent;
use App\Models\Shift;
use App\Models\TimeAdjustment;
use App\Models\User;
use App\Services\LeaveService;
use App\Support\ApprovalNotices;
use App\Support\PunchNotices;
use App\Support\WelfareLoan;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveReasonSeeder;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** หน้า LIFF หลังผูกบัญชี: ลางาน · แจ้งเวลา · อนุมัติ 2 ลำดับจาก LINE · ข้อมูลของฉัน · ปิดเองเมื่อไม่ใช้ 10 นาที */
class LiffPagesTest extends TestCase
{
    use RefreshDatabase;

    private Employee $director;

    private Employee $boss;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-18 10:00:00');          // ศุกร์
        CarbonImmutable::setTestNow('2026-09-18 10:00:00');
        config(['hr.liff_id' => 'x', 'hr.line_login_channel_id' => 'y']);
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);
        Shift::create([
            'code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true,
        ]);
        $make = fn (string $code, array $extra = []) => Employee::create($extra + ['employee_code' => $code, 'scan_pin' => $code, 'first_name' => "คน{$code}", 'start_date' => '2015-01-01'])
            ->forceFill(['line_user_id' => 'U'.str_pad($code, 32, '0')]);
        $this->director = tap($make('1'))->save();
        $this->boss = tap($make('2'))->save();
        $this->staff = tap($make('3', ['manager_id' => $this->boss->id, 'director_id' => $this->director->id]))->save();
        foreach ([$this->director, $this->boss, $this->staff] as $employee) {
            PdpaConsent::record($employee, $employee->line_user_id);
        }
    }

    public function test_home_time_slots_and_punch_notices(): void
    {
        $punch = fn (string $time, string $source = 'finger') => AttendancePunch::create(['source' => $source, 'device_sn' => 'D1', 'pin' => $this->staff->scan_pin, 'punched_at' => "2026-09-18 {$time}:00", 'status' => 0]);
        $at = fn (string $time) => tap(CarbonImmutable::parse("2026-09-18 {$time}"), function ($now) {
            Carbon::setTestNow($now);
            CarbonImmutable::setTestNow($now);
        });
        $codes = fn () => HrNotification::where('employee_id', $this->staff->id)->pluck('dedupe_key')->all();
        Employee::whereKeyNot($this->staff->id)->update(['line_user_id' => null]);   // เหลือผู้รับคนเดียว นับการ์ดง่าย
        $device = Device::create(['sn' => 'D1', 'name' => 'สำนักงาน', 'is_active' => true, 'last_seen_at' => now()]);

        // 08:35 ข้อมูลเครื่องสด ไม่มีเวลาเข้า → เตือน N01 ครั้งเดียว · เครื่องเงียบ = ไม่เตือน (กันเตือนผิด)
        $device->update(['last_seen_at' => $at('08:35')->subHour()]);
        $this->assertSame(0, PunchNotices::remind());
        $device->update(['last_seen_at' => now()]);
        $this->assertSame(1, PunchNotices::remind());
        $this->assertSame(0, PunchNotices::remind());
        $this->assertSame(['punch-in-'.$this->staff->id.'-2026-09-18'], $codes());

        // 13:02 ออกพักแล้วไม่ลงกลับ → การ์ดหน้าแรกขึ้น "ขาด" + เตือน พร้อมปุ่มใบบันทึกเวลา
        $punch('07:55');
        $punch('12:03');
        $device->update(['last_seen_at' => $at('13:02')]);
        $this->as($this->staff)->get('/liff/home')->assertOk()->assertSeeInOrder(['เข้า', '07:55', 'ออกพัก', '12:03', 'กลับเข้า', 'ขาด', 'ยื่นใบบันทึกเวลา']);
        $this->assertSame(1, PunchNotices::remind());
        $card = HrNotification::latest('id')->first();
        $this->assertSame("ยังไม่ลงเวลากลับเข้างาน\nวันที่\tศ. 18 ก.ย. 2569\nวันนี้\tเข้า 07:55 · ออกพัก 12:03\nถ้ากลับมาแล้ว ลงเวลาตอนนี้ได้เลย ถ้าลืม ยื่นใบบันทึกเวลา", $card->body);
        $this->assertSame('/liff/time/adjust?work_date=2026-09-18', $card->buttons[0]['path']);

        // ลงกลับเข้าแล้ว → หน้าแรกครบ 3 ช่อง ไม่มีคำเตือน · 18:05 ไม่มีเวลาออก → N03 · มีใบลา = ไม่เตือน
        $punch('12:55');
        $this->as($this->staff)->get('/liff/home')->assertSee('12:55')->assertDontSee('ขาด');
        $device->update(['last_seen_at' => $at('18:05')]);
        $this->assertSame(1, PunchNotices::remind());
        $this->assertSame('N03', HrNotification::latest('id')->value('code'));

        // ลงเวลาผ่าน LINE สำเร็จ → การ์ดบอกจุดที่ลงตามเวลาของกะ
        PunchNotices::success($this->staff, $punch('18:10', 'gps'), 'สำนักงานใหญ่');
        $ok = HrNotification::latest('id')->first();
        $this->assertSame('HR · ลงเวลาสำเร็จ', $ok->title);
        $this->assertStringStartsWith("ออกงาน 18:10\nวันที่\tศ. 18 ก.ย. 2569\nสถานที่\tสำนักงานใหญ่\nวันนี้\tเข้า 07:55", $ok->body);
        $this->assertStringContainsString('สำนักงานใหญ่', $ok->body);
    }

    public function test_ot_notices_and_home_line(): void
    {
        $at = fn (string $time) => tap(CarbonImmutable::parse("2026-09-18 {$time}"), function ($now) {
            Carbon::setTestNow($now);
            CarbonImmutable::setTestNow($now);
        });
        $last = fn (string $code) => HrNotification::where('code', $code)->latest('id')->first();

        // N12: หัวหน้าสร้าง OT ฉุกเฉิน → พนักงานได้การ์ดรอยินยอม · หน้าแรกขึ้นบรรทัด OT
        $this->as($this->boss)->post('/liff/approve/ot', ['employee_id' => $this->staff->id, 'start_time' => '17:00', 'end_time' => '19:00', 'reason' => 'งานด่วน'])->assertSessionHasNoErrors();
        $this->assertSame($this->staff->id, $last('N12')->employee_id);
        $this->assertStringContainsString("เวลา\t17:00–19:00", $last('N12')->body);
        $this->as($this->staff)->get('/liff/home')->assertSeeInOrder(['OT 17:00–19:00', 'รอคุณยินยอม']);

        // เตือนหัวหน้าซ้ำ 16:40 เฉพาะคำขอที่ยังรออนุมัติ ครั้งเดียว
        $pending = OtRequest::create(['employee_id' => $this->staff->id, 'work_date' => '2026-09-18', 'start_time' => '19:00', 'end_time' => '20:00', 'rate' => 1.5, 'requested_minutes' => 60, 'reason' => 'x']);
        $this->assertSame(1, ApprovalNotices::otReminder());
        $this->assertSame(0, ApprovalNotices::otReminder());
        $this->assertSame([$this->boss->id, 'HR · คำขอ OT วันนี้ยังรออนุมัติ'], [$last('N47')->employee_id, $last('N47')->title]);
        $pending->delete();

        // N13: เมื่อวานออกเกินเลิกกะ 60 นาที ไม่มี OT อนุมัติ → การ์ดเดียวถึงหัวหน้า
        AttendanceDay::create(['employee_id' => $this->staff->id, 'work_date' => '2026-09-17', 'shift_id' => Shift::first()->id, 'day_type' => 'work', 'status' => 'present',
            'first_in' => '2026-09-17 07:55:00', 'last_out' => '2026-09-17 18:30:00', 'ot_minutes' => 0]);
        $this->assertSame(1, ApprovalNotices::unapprovedOvertime());
        $this->assertSame(0, ApprovalNotices::unapprovedOvertime());
        $this->assertSame($this->boss->id, $last('N13')->employee_id);
        $this->assertStringContainsString("{$this->staff->full_name}\tออก 18:30", $last('N13')->body);

        // OT อนุมัติถึง 19:00: 18:05 ไม่เตือนออก · 20:05 สแกนสุดท้ายยังเป็นจุดเลิกกะ → เตือน "ยังไม่พบเวลาเลิก OT"
        OtRequest::where('employee_id', $this->staff->id)->update(['status' => 'approved']);
        Employee::whereKeyNot($this->staff->id)->update(['line_user_id' => null]);
        foreach (['07:55', '17:02'] as $time) {
            AttendancePunch::create(['source' => 'finger', 'device_sn' => 'D1', 'pin' => $this->staff->scan_pin, 'punched_at' => "2026-09-18 {$time}:00", 'status' => 0]);
        }
        $device = Device::create(['sn' => 'D1', 'name' => 'สำนักงาน', 'is_active' => true, 'last_seen_at' => $at('18:05')]);
        $this->assertSame(0, PunchNotices::remind());
        $device->update(['last_seen_at' => $at('20:05')]);
        $this->assertSame(1, PunchNotices::remind());
        $this->assertStringStartsWith("ยังไม่พบเวลาเลิก OT\n", $last('N03')->body);
        $this->assertStringContainsString("OT ที่อนุมัติ\t17:00–19:00", $last('N03')->body);
    }

    /** เปิด LIFF เป็นพนักงานคนนั้น (ข้ามการตรวจ ID token ซึ่ง LiffLinkTest ครอบแล้ว) */
    private function as(Employee $employee): static
    {
        return $this->withSession(['liff.line_user_id' => $employee->line_user_id, 'liff.seen_at' => now()->timestamp]);
    }

    public function test_leave_goes_through_two_approvers_in_line(): void
    {
        Storage::fake('local');
        $vacation = LeaveType::where('code', '06')->firstOrFail();   // พักร้อน: ลำดับ 2 = กรรมการ
        $query = ['leave_type_id' => $vacation->id, 'day_part' => 'full', 'start_date' => '2026-09-28', 'end_date' => '2026-09-29'];

        $this->as($this->staff)->get('/liff/leave/new')->assertOk()->assertSee($vacation->name);
        $this->as($this->staff)->get('/liff/leave/new?'.http_build_query($query))->assertOk()->assertSee('ตรวจสอบใบลา')->assertSee('คงเหลือหลังลา')->assertSee('ยืนยันส่งใบลา');
        // ผิดกฎ (ยื่นย้อนหลัง) → เห็นเหตุผล ไม่มีปุ่มส่ง และส่งตรงก็ไม่ผ่าน
        $late = ['start_date' => '2026-09-01', 'end_date' => '2026-09-01'] + $query;
        $this->as($this->staff)->get('/liff/leave/new?'.http_build_query($late))->assertSee('ยื่นใบลานี้ไม่ได้')->assertDontSee('ยืนยันส่งใบลา');
        $this->as($this->staff)->post('/liff/leave', $late)->assertSessionHasErrors('leave');
        $this->assertSame(0, LeaveRequest::count());

        $this->as($this->staff)->post('/liff/leave', $query + ['attachment' => UploadedFile::fake()->image('cert.jpg')])->assertRedirect('/liff/leave');
        $leave = LeaveRequest::sole();
        $this->assertSame([2.0, 'pending', $this->staff->id], [$leave->days, $leave->status, $leave->employee_id]);
        Storage::disk('local')->assertExists($leave->attachment_path);

        $decide = fn (Employee $who, int $approve, array $extra = []) => $this->as($who)->post("/liff/requests/leave/{$leave->id}/decide", ['approve' => $approve] + $extra);
        $decide($this->staff, 1)->assertForbidden();                                   // อนุมัติของตัวเองไม่ได้
        $decide($this->director, 1)->assertForbidden();                                // กรรมการยังไม่ถึงคิว
        $this->as($this->boss)->get('/liff/approve')->assertOk()->assertSee('คน3')->assertSee('อนุมัติลำดับ 1');
        $decide($this->boss, 0)->assertSessionHasErrors('note');                       // ไม่อนุมัติต้องมีเหตุผล
        $decide($this->boss, 1)->assertSessionHas('ok');
        $this->assertSame(['pending', $this->boss->id], [$leave->refresh()->status, $leave->approved1_by_employee_id]);
        $decide($this->boss, 1)->assertForbidden();                                    // หัวหน้าอนุมัติซ้ำเป็นลำดับ 2 ไม่ได้
        $this->as($this->boss)->get('/liff/approve')->assertDontSee('อนุมัติลำดับ');
        $this->as($this->director)->get('/liff/approve')->assertSee('อนุมัติลำดับ 2');
        $decide($this->director, 1);
        $this->assertSame(['approved', $this->director->id, 'คน1'], [$leave->refresh()->status, $leave->decided_by_employee_id, $leave->decided_by_name]);
        $this->as($this->staff)->post("/liff/requests/leave/{$leave->id}/cancel")->assertForbidden();   // อนุมัติแล้วยกเลิกเองไม่ได้
    }

    public function test_approve_page_has_tabs_and_approves_all_ot_shown(): void
    {
        $this->as($this->staff)->post('/liff/leave', ['leave_type_id' => LeaveType::where('code', '06')->value('id'), 'day_part' => 'full', 'start_date' => '2026-09-28', 'end_date' => '2026-09-29'])->assertRedirect('/liff/leave');   // ยื่นก่อนมีเพื่อนร่วมทีม จึงไม่ต้องเลือกผู้ปฏิบัติงานแทน
        $other = tap(Employee::create(['employee_code' => '9', 'scan_pin' => '9', 'first_name' => 'คน9', 'start_date' => '2015-01-01', 'manager_id' => $this->boss->id]))->save();
        $ot = fn (Employee $e, string $date) => OtRequest::create(['employee_id' => $e->id, 'work_date' => $date, 'start_time' => '17:00', 'end_time' => '19:00',
            'rate' => 1.5, 'requested_minutes' => 120, 'reason' => 'เทคอนกรีต', 'status' => 'pending']);
        [$a, $b] = [$ot($this->staff, '2026-09-18'), $ot($other, '2026-09-18')];

        // ไม่ระบุแท็บ = แท็บแรกที่มีรายการ (ใบลา) · แท็บ OT มีปุ่มอนุมัติทั้งหมดและปุ่ม OT ฉุกเฉิน
        $this->as($this->boss)->get('/liff/approve')->assertOk()->assertSee('ใบลา · 1')->assertSee('OT · 2')->assertSee('ใบบันทึกเวลา · 0')
            ->assertDontSee('เทคอนกรีต')->assertDontSee('อนุมัติ OT ทั้งหมด')->assertDontSee('OT ฉุกเฉิน');
        $this->as($this->boss)->get('/liff/approve?tab=ot')->assertSee('อนุมัติ OT ทั้งหมด 2 รายการ')->assertSee('รวม 4 ชั่วโมง')->assertSee('OT ฉุกเฉิน')->assertDontSee('หลักฐาน');   // ไม่มีการ์ดใบลาในแท็บ OT
        $this->as($this->boss)->get('/liff/approve?tab=adjust')->assertSee('ไม่มีใบบันทึกเวลารอคุณอนุมัติ');

        // อนุมัติเฉพาะใบที่อยู่ในกล่องยืนยัน: ใบที่เข้ามาทีหลัง ($c) และใบของคนนอกทีมไม่ถูกแตะ
        $c = $ot($other, '2026-09-21');
        $outside = $ot($this->director, '2026-09-18');
        $this->as($this->boss)->post('/liff/requests/ot/approve-all', ['ids' => [$a->id, $b->id, $outside->id]])->assertSessionHas('ok', 'อนุมัติ OT แล้ว 2 รายการ');
        $this->assertSame(['approved', 'approved', 'pending', 'pending'], [$a->refresh()->status, $b->refresh()->status, $c->refresh()->status, $outside->refresh()->status]);
        $this->assertSame($this->boss->id, $a->decided_by_employee_id);
        $this->assertSame('pending', LeaveRequest::sole()->status);
        $this->as($this->staff)->post('/liff/requests/ot/approve-all', ['ids' => [$c->id]])->assertSessionHas('ok', 'อนุมัติ OT แล้ว 0 รายการ');
        $this->assertSame('pending', $c->refresh()->status);
        $this->as($this->boss)->get('/liff/approve?tab=ot')->assertSee('OT · 1')->assertDontSee('อนุมัติ OT ทั้งหมด');   // เหลือใบเดียว = กดในการ์ด
    }

    public function test_hourly_leave_and_substitute_from_team(): void
    {
        $sick = LeaveType::where('code', '11')->firstOrFail();
        $vacation = LeaveType::where('code', '06')->firstOrFail();
        $personal = LeaveType::where('code', '01')->firstOrFail();
        $hourly = ['day_part' => 'hour', 'hours' => 2, 'start_date' => '2026-09-18', 'end_date' => '2026-09-18'];

        // พักร้อนไม่มีรายชั่วโมง · ลาป่วย 2 ชม. = 0.25 วัน
        $this->as($this->staff)->get('/liff/leave/new?'.http_build_query(['leave_type_id' => $vacation->id] + $hourly))->assertSee('ลารายชั่วโมงไม่ได้');
        $this->as($this->staff)->get('/liff/leave/new?'.http_build_query(['leave_type_id' => $sick->id] + $hourly))->assertSee('2 ชม.')->assertSee('ยืนยันส่งใบลา');
        $this->as($this->staff)->post('/liff/leave', ['leave_type_id' => $sick->id, 'reason' => 'ปวดท้องมาก'] + $hourly)->assertRedirect('/liff/leave');
        $this->assertSame(['hour', 0.25], [LeaveRequest::sole()->day_part, (float) LeaveRequest::sole()->days]);

        // ลากิจ: ต้องเลือกผู้ปฏิบัติงานแทนจากเพื่อนร่วมทีม (หัวหน้าคนเดียวกัน)
        $mate = tap(Employee::create(['employee_code' => '4', 'scan_pin' => '4', 'first_name' => 'คน4', 'start_date' => '2015-01-01', 'manager_id' => $this->boss->id]))->save();
        $query = ['leave_type_id' => $personal->id, 'day_part' => 'full', 'start_date' => '2026-09-22', 'end_date' => '2026-09-22'];
        $this->as($this->staff)->get('/liff/leave/new?'.http_build_query($query))->assertSee('ผู้ปฏิบัติงานแทน')->assertSee('คน4');
        $this->as($this->staff)->post('/liff/leave', $query)->assertSessionHasErrors('substitute_employee_id');
        $this->as($this->staff)->post('/liff/leave', $query + ['substitute_employee_id' => $this->director->id])->assertSessionHasErrors('substitute_employee_id');
        $this->as($this->staff)->post('/liff/leave', $query + ['substitute_employee_id' => $mate->id, 'reason' => 'ไปงานบวช'])->assertRedirect('/liff/leave');
        $this->assertSame($mate->id, LeaveRequest::latest('id')->first()->substitute_employee_id);
        // ผู้อนุมัติเห็นเหตุผลลากิจ แต่ไม่เห็นเหตุผลของใบลาป่วย (ข้อมูลสุขภาพ — ข้อกำหนด 2)
        $this->as($this->boss)->get('/liff/approve')->assertSee('ผู้ปฏิบัติงานแทน')->assertSee('คน4')->assertSee('ไปงานบวช')->assertDontSee('ปวดท้องมาก');
    }

    /** ปฏิทินวันหยุดใน LIFF: เฉพาะปฏิทินของพนักงาน · วันหยุดถัดไปรวมวันติดกัน · ปุ่มในหน้าแรก */
    public function test_holiday_calendar_shows_own_calendar_and_next_holiday(): void
    {
        $add = fn (string $date, string $name, string $type = 'public', ?string $calendar = null) => Holiday::create(compact('date', 'name', 'type', 'calendar'));
        $add('2026-10-13', 'วันนวมินทรมหาราช');
        $add('2026-10-14', 'วันนวมินทรมหาราช');
        $add('2026-10-23', 'วันปิยมหาราช');
        $add('2026-10-04', 'วันหยุดหลังจ่ายค่าแรง', 'payday', 'site');
        $add('2027-01-01', 'วันขึ้นปีใหม่');

        $this->as($this->staff)->get('/liff/home')->assertSee('href="'.route('liff.holidays').'"', false);
        // วันนี้ 18 ก.ย. 2026 · พนักงานใช้ปฏิทินสำนักงาน → ไม่เห็นวันหยุดเฉพาะไซต์งาน
        $this->as($this->staff)->get('/liff/holidays')->assertOk()
            ->assertSeeInOrder(['วันหยุดถัดไป', 'วันนวมินทรมหาราช', 'หยุด 2 วัน', 'อีก', '25', 'ตุลาคม 2569', 'วันปิยมหาราช'])
            ->assertSee('class="month on" data-m="10"', false)->assertSee('ปฏิทินสำนักงาน')
            ->assertDontSee('วันหยุดหลังจ่ายค่าแรง')->assertDontSee('วันขึ้นปีใหม่');
        $this->get('/liff/holidays?year=2027')->assertSee('วันขึ้นปีใหม่')->assertSee('มกราคม 2570')->assertSee('class="month on" data-m="1"', false);
        $this->get('/liff/holidays?year=2030')->assertSee('ยังไม่มีวันหยุดของปี 2573');

        $this->staff->forceFill(['holiday_calendar' => 'site'])->save();
        $this->get('/liff/holidays')->assertSee('วันหยุดหลังจ่ายค่าแรง')->assertSee('ปฏิทินไซต์งาน');
    }

    /** คำสั่ง 12 ธ.ค. 2026: ลาไม่รับค่าจ้างหมวดเดียว ปีละ 5 วัน ล่วงหน้า 1 วัน · ไม่ขึ้นให้เลือกจนกว่าลากิจและลาพักร้อนหมด · เตือนผลต่อโบนัส */
    public function test_unpaid_leave_shows_only_after_personal_and_annual_leave_are_used_up(): void
    {
        [$paid, $unpaid, $annual] = array_map(fn (string $code) => LeaveType::where('code', $code)->firstOrFail(), ['01', '02', '06']);
        $query = ['leave_type_id' => $unpaid->id, 'day_part' => 'full', 'start_date' => '2026-09-21', 'end_date' => '2026-09-21'];
        $page = fn (array $input = []) => $this->as($this->staff)->get('/liff/leave/new?'.http_build_query($input + $query));
        $use = fn (LeaveType $type, float $days, string $date) => LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $type->id, 'start_date' => $date, 'end_date' => $date, 'day_part' => 'full', 'days' => $days])
            ->forceFill(['status' => 'approved'])->saveQuietly();
        $form = fn () => $this->as($this->staff)->get('/liff/leave/new');
        $warn = 'มีผลต่อการประเมินผลปลายปีและการพิจารณาโบนัส';

        // ลากิจและลาพักร้อนยังเหลือ: ไม่ขึ้นใน drop-down และเปิดลิงก์ตรงก็ยื่นไม่ได้
        $form()->assertDontSee('ลาไม่รับค่าจ้าง ·')->assertDontSee('ลากิจฉุกเฉินไม่ได้รับค่าจ้าง');
        $page()->assertSee('ต้องใช้สิทธิ์ ลากิจได้รับค่าจ้าง')->assertSee('ต้องใช้สิทธิ์ ลาพักร้อน')->assertDontSee('ยืนยันส่งใบลา');
        $use($paid, 7, '2026-01-05');
        $form()->assertDontSee('ลาไม่รับค่าจ้าง ·');                                       // ลาพักร้อนยังเหลือ
        $use($annual, (float) app(LeaveService::class)->balance($this->staff, $annual, 2026)['remaining'], '2026-02-02');

        $form()->assertSee('ลาไม่รับค่าจ้าง · เหลือ 5')->assertSee($warn);
        $page()->assertSee($warn)->assertSee('ยืนยันส่งใบลา')->assertDontSee('เปลี่ยนเป็นลาพักร้อน');
        $page(['start_date' => '2026-09-18', 'end_date' => '2026-09-18'])->assertSee('ต้องยื่นล่วงหน้าอย่างน้อย 1 วัน');
        $use($unpaid, 5, '2026-03-02');
        $page()->assertSee('โควตาไม่พอ')->assertDontSee('ยืนยันส่งใบลา');                   // ครบ 5 วัน/ปีแล้ว
    }

    /** ข้อกำหนด 3.5 + กฎ V1/V5: ลากิจเลือกเหตุผลจาก Drop-down — สาเหตุกับผู้เกี่ยวข้องต้องเป็นคู่ที่อนุญาต */
    public function test_personal_leave_reason_comes_from_dropdown(): void
    {
        $this->seed(LeaveReasonSeeder::class);
        $funeral = LeaveReason::where('code', 'K06')->firstOrFail();
        [$self, $mother] = [LeaveRelative::where('code', 'P01')->value('id'), LeaveRelative::where('code', 'P03')->value('id')];
        $query = ['leave_type_id' => LeaveType::where('code', '01')->value('id'), 'day_part' => 'full', 'start_date' => '2026-09-22', 'end_date' => '2026-09-22'];
        $pair = ['leave_reason_id' => $funeral->id, 'leave_relative_id' => $mother];
        $page = fn (array $input) => $this->as($this->staff)->get('/liff/leave/new?'.http_build_query($input + $query));

        $this->as($this->staff)->get('/liff/leave/new')->assertOk()->assertSee('id="why"', false)->assertSee('name="leave_relative_id"', false);
        $page([])->assertSee('กรุณาเลือกสาเหตุและผู้เกี่ยวข้อง')->assertDontSee('ยืนยันส่งใบลา');
        $page(['leave_relative_id' => $self] + $pair)->assertSee('กรุณาเลือกสาเหตุและผู้เกี่ยวข้อง');          // งานศพ + ตนเอง ไม่ใช่คู่ที่อนุญาต
        $page(['end_date' => '2026-09-24'] + $pair)->assertSee('ลาได้ไม่เกินครั้งละ 2 วัน');
        $page($pair + ['reason' => 'งานศพที่ลำปาง'])->assertSee('งานศพบุคคลในครอบครัว')->assertSee('มารดา')->assertSee('งานศพที่ลำปาง')->assertSee('ยังไม่แนบ')->assertSee('ยืนยันส่งใบลา');
        // ประเภทอื่นไม่ต้องเลือกสาเหตุ
        $page(['leave_type_id' => LeaveType::where('code', '06')->value('id'), 'start_date' => '2026-09-28', 'end_date' => '2026-09-28'])->assertSee('ยืนยันส่งใบลา');

        $this->as($this->staff)->post('/liff/leave', $query)->assertSessionHasErrors('leave');
        $this->assertSame(0, LeaveRequest::count());
        $this->as($this->staff)->post('/liff/leave', $query + $pair + ['reason' => 'พิมพ์เอง'])->assertRedirect('/liff/leave');
        $leave = LeaveRequest::sole();
        $this->assertSame([$funeral->id, $mother, 'งานศพบุคคลในครอบครัว · มารดา — พิมพ์เอง'], [$leave->leave_reason_id, $leave->leave_relative_id, $leave->reason]);
        $this->as($this->boss)->get('/liff/approve')->assertSee('งานศพบุคคลในครอบครัว · มารดา');
        $this->as($this->staff)->get('/liff/leave')->assertSee('สาเหตุ: งานศพบุคคลในครอบครัว · มารดา');
        $this->as($this->staff)->get('/liff/home')->assertSee('ใบลาที่รอแนบหลักฐาน');   // ลากิจต้องมีหลักฐานทุกครั้ง (ระเบียบ 5.4.7)

        // แนบไฟล์ตั้งแต่หน้าแรก → หน้าสรุปบอกว่าแนบแล้ว → กดยืนยัน (ไม่ต้องแนบซ้ำ) ใบลาได้ไฟล์นั้น
        Storage::fake('local');
        $next = $pair + ['start_date' => '2026-09-25', 'end_date' => '2026-09-25', 'reason' => 'งานศพ'] + $query;
        $this->as($this->staff)->post('/liff/leave/new', $next + ['attachment' => UploadedFile::fake()->image('death.jpg')])
            ->assertRedirectContains('start_date=2026-09-25');
        $this->get('/liff/leave/new?'.http_build_query($next))->assertSee('แนบแล้ว')->assertDontSee('ยังไม่แนบ');
        $this->post('/liff/leave', $next)->assertRedirect('/liff/leave');
        Storage::disk('local')->assertExists(LeaveRequest::latest('id')->first()->attachment_path);
        $this->get('/liff/leave/new')->assertDontSee('แนบไว้แล้ว');   // ใบใหม่ไม่ติดไฟล์ของใบก่อน

        // มีชื่อมารดาในประวัติครอบครัว (3.7) → ต้องเลือกชื่อ และชื่อขึ้นในใบลา · ค่าเก่าที่พิมพ์ "มารดา" เองก็นับ
        EmployeeForm::create(['employee_id' => $this->staff->id, 'form' => 'profile', 'year' => 0, 'section' => 'family', 'data' => [
            ['name' => 'นายสมชาย ใจดี', 'relation' => 'P02'], ['name' => 'นางสมศรี ใจดี', 'relation' => 'มารดา'],
        ]]);
        $this->get('/liff/leave/new')->assertSee('id="person"', false)->assertViewHas('family', ['P02' => ['นายสมชาย ใจดี'], 'P03' => ['นางสมศรี ใจดี']]);
        $third = $pair + ['start_date' => '2026-09-29', 'end_date' => '2026-09-29'] + $query;
        $page($third)->assertSee('กรุณาเลือกชื่อมารดาจากประวัติครอบครัว');
        $page($third + ['relative_person' => 'นายสมชาย ใจดี'])->assertSee('กรุณาเลือกชื่อมารดา');      // ชื่อบิดาใช้กับมารดาไม่ได้
        $page($third + ['relative_person' => 'นางสมศรี ใจดี'])->assertSee('นางสมศรี ใจดี')->assertSee('ยืนยันส่งใบลา');
        $this->post('/liff/leave', $third + ['relative_person' => 'นางสมศรี ใจดี'])->assertRedirect('/liff/leave');
        $this->assertSame('งานศพบุคคลในครอบครัว · มารดา (นางสมศรี ใจดี)', LeaveRequest::latest('id')->first()->reason);
    }

    public function test_time_adjustment_and_ot_requests(): void
    {
        Storage::fake('local');
        $adjust = fn (array $data) => $this->as($this->staff)->post('/liff/time/adjust', $data);

        $this->as($this->staff)->get('/liff/time/adjust')->assertOk()->assertSee('เข้างาน 08:00')->assertSee('เลิกงาน 17:00');
        $adjust(['work_date' => '2026-09-10', 'points' => ['in'], 'cause' => 'T01'])->assertSessionHasErrors('work_date');   // เกิน 2 วันทำงาน
        $adjust(['work_date' => '2026-09-17', 'points' => ['in'], 'cause' => 'T04'])->assertSessionHasErrors(['detail', 'attachment']);
        $adjust(['work_date' => '2026-09-17', 'points' => ['in', 'out'], 'cause' => 'T01'])->assertRedirect('/liff/time');
        $adjust(['work_date' => '2026-09-17', 'points' => ['in'], 'cause' => 'T01']);                                       // ยื่นซ้ำจุดเดิม = ไม่สร้างเพิ่ม
        $this->assertSame(['08:00:00', '17:00:00'], TimeAdjustment::orderBy('punch_time')->pluck('punch_time')->all());
        // จุดที่มีเวลาสแกนแล้วเลือกไม่ได้ (ข้อกำหนด 5.2): สแกน 08:05 นับเป็นจุดเข้างาน 08:00 — จุดเลิกงานยังยื่นได้
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '3', 'punched_at' => '2026-09-16 08:05:00']);
        $this->as($this->staff)->get('/liff/time/adjust?work_date=2026-09-16')->assertSee('มีเวลาสแกนของจุดนี้แล้ว');
        $adjust(['work_date' => '2026-09-16', 'points' => ['in', 'out'], 'cause' => 'T01'])->assertRedirect('/liff/time');
        $this->assertSame(['17:00:00'], TimeAdjustment::whereDate('work_date', '2026-09-16')->pluck('punch_time')->all());

        // ใบบันทึกเวลา: หัวหน้าอนุมัติลำดับ 1 แล้วรอฝ่ายบุคคล (อนุมัติที่เว็บ) — ยังไม่มีเวลาเพิ่มจนกว่าจะครบ
        $first = TimeAdjustment::first();
        $this->as($this->boss)->post("/liff/requests/adjust/{$first->id}/decide", ['approve' => 1]);
        $this->assertSame(['pending', null], [$first->refresh()->status, $first->attendance_punch_id]);
        $this->assertTrue($first->awaitsSecond());
        $this->as($this->staff)->post("/liff/requests/adjust/{$first->id}/cancel")->assertSessionHas('ok');
        $this->assertSame('cancelled', $first->refresh()->status);

        $ot = fn (array $data) => $this->as($this->staff)->post('/liff/time/ot', $data + ['work_date' => '2026-09-18', 'start_time' => '17:00', 'end_time' => '19:00', 'reason' => 'เทคอนกรีต']);
        $ot([])->assertRedirect('/liff/time');
        $ot([])->assertSessionHasErrors('work_date');                                   // ช่วงเวลาซ้อน
        $request = OtRequest::sole();
        $this->assertSame([120, 1.5], [$request->requested_minutes, $request->rate]);
        $this->as($this->boss)->post("/liff/requests/ot/{$request->id}/decide", ['approve' => 1]);
        $this->assertSame('approved', $request->refresh()->status);                    // OT ลำดับเดียว

        Carbon::setTestNow('2026-09-18 16:45:00');
        CarbonImmutable::setTestNow('2026-09-18 16:45:00');
        $ot(['start_time' => '19:00', 'end_time' => '20:00'])->assertSessionHasErrors('work_date');   // เลย 16:30 ของวันนี้
        // ข้อกำหนด 4.5: OT ของวันทำงานเริ่มหลังเลิกกะ (17:00) · วันหยุดประจำสัปดาห์ทำได้ทั้งวัน
        $ot(['work_date' => '2026-09-19', 'start_time' => '08:00', 'end_time' => '12:00'])->assertSessionHasErrors('work_date');   // เสาร์ = วันทำงานของกะนี้
        $ot(['work_date' => '2026-09-20', 'start_time' => '08:00', 'end_time' => '12:00'])->assertRedirect('/liff/time');          // อาทิตย์
    }

    public function test_required_attachment_scanner_offline_forgot_count_and_deductions(): void
    {
        Storage::fake('local');
        $this->seed(LeaveReasonSeeder::class);
        $page = fn (array $query) => $this->as($this->staff)->get('/liff/leave/new?'.http_build_query($query));

        // ลาป่วยมีใบรับรองแพทย์ และสาเหตุปฐมนิเทศ: ต้องแนบตอนยื่น · ลาป่วยไม่ได้รับค่าจ้างถูกตัดออก · ลาป่วยสองแบบอยู่ติดกัน
        LeaveType::create(['code' => '20', 'name' => 'ลาคลอด', 'is_paid' => true, 'unlimited_quota' => true]);
        LeaveType::create(['code' => '24', 'name' => 'ลาป่วยเนื่องจากการทำงาน', 'is_paid' => true, 'unlimited_quota' => true]);
        $this->as($this->staff)->get('/liff/leave/new')->assertDontSee('ลาป่วยไม่ได้รับค่าจ้าง')
            ->assertSeeInOrder(['ลาป่วยมีใบรับรองแพทย์', 'ลาป่วยไม่มีใบรับรองแพทย์', 'ลาป่วยเนื่องจากการทำงาน', 'ลาพักร้อน', '<optgroup label="ลาอื่นๆ">', 'ลาคลอด'], false);
        $sick = ['leave_type_id' => LeaveType::where('code', '03')->value('id'), 'start_date' => '2026-09-17', 'end_date' => '2026-09-17', 'day_part' => 'full'];
        $page($sick)->assertSee('ต้องแนบหลักฐานตอนยื่น')->assertDontSee('ยืนยันส่งใบลา');
        $school = ['leave_type_id' => LeaveType::where('code', '01')->value('id'), 'leave_reason_id' => LeaveReason::where('code', 'K08')->value('id'),
            'leave_relative_id' => LeaveRelative::where('code', 'P05')->value('id'), 'start_date' => '2026-09-28', 'end_date' => '2026-09-28', 'day_part' => 'full'];
        $page($school)->assertSee('สาเหตุนี้ต้องแนบหลักฐานตอนยื่น');
        $this->as($this->staff)->post('/liff/leave', $school)->assertSessionHasErrors('leave');
        $this->as($this->staff)->post('/liff/leave/new', $school + ['attachment' => UploadedFile::fake()->create('school.pdf', 20, 'application/pdf')]);
        $page($school)->assertDontSee('ต้องแนบหลักฐานตอนยื่น')->assertSee('ยืนยันส่งใบลา');

        // ตรวจไฟล์แนบด้วย Gemini: มั่นใจว่าไม่ใช่ใบรับรองแพทย์ = ไม่รับไฟล์ · ใช่ = ผ่านและเก็บผลให้ผู้อนุมัติเห็น · ระบบล่ม = ให้ผ่าน
        config(['services.gemini.key' => 'k']);
        $answer = fn (bool $match) => ['candidates' => [['content' => ['parts' => [['text' => json_encode(['match' => $match, 'confident' => true])]]]]]];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()->push($answer(false))->push($answer(true))->pushStatus(500)]);
        $upload = fn () => $this->as($this->staff)->post('/liff/leave/new', $sick + ['attachment' => UploadedFile::fake()->image('cert.jpg')]);
        $upload()->assertSessionHasErrors('attachment');
        $this->assertNull(session('liff.leave_file'));
        $upload()->assertSessionHasNoErrors();
        $this->assertSame('ok', session('liff.leave_file.check'));
        $this->as($this->staff)->post('/liff/leave', $sick)->assertRedirect('/liff/leave');
        $this->assertSame('ok', LeaveRequest::latest('id')->first()->attachment_check);
        $upload()->assertSessionHasNoErrors();
        $this->assertSame('unverified', session('liff.leave_file.check'));
        config(['services.gemini.key' => null]);

        // T03 เครื่องเสีย/ขาดการติดต่อ ขึ้นเฉพาะตอนเครื่องสแกน offline
        $device = Device::create(['sn' => 'ZK1', 'name' => 'หน้าออฟฟิศ', 'last_seen_at' => now()]);
        $adjust = fn (array $data) => $this->as($this->staff)->post('/liff/time/adjust', $data);
        $this->as($this->staff)->get('/liff/time/adjust')->assertDontSee('เครื่องเสียหรือขาดการติดต่อ');
        $adjust(['work_date' => '2026-09-18', 'points' => ['in'], 'cause' => 'T03', 'attachment' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasErrors('work_date');
        $device->update(['last_seen_at' => now()->subHour()]);          // เครื่องแบบดึงตรงติดต่อเป็นรอบ ยังถือว่าออนไลน์
        $this->as($this->staff)->get('/liff/time/adjust')->assertDontSee('เครื่องเสียหรือขาดการติดต่อ');
        Device::create(['sn' => 'POC', 'name' => 'เครื่องทดลอง', 'last_seen_at' => now()->subMonths(2)]);   // เครื่องเลิกใช้ไม่นำมาตัดสิน
        $this->as($this->staff)->get('/liff/time/adjust')->assertDontSee('เครื่องเสียหรือขาดการติดต่อ');
        $device->update(['last_seen_at' => now()->subHours(27)]);
        $this->as($this->staff)->get('/liff/time/adjust')->assertSee('เครื่องเสียหรือขาดการติดต่อ');

        // คัดกรอง "เครื่องไม่อ่าน": คนอื่นสแกนเครื่องเดียวกันได้ในช่วงนั้น = เข้าข่ายลืมสแกน → นับในจำนวนครั้งลืมลงเวลา
        $adjust(['work_date' => '2026-09-17', 'points' => ['in', 'out'], 'cause' => 'T02'])->assertRedirect('/liff/time');
        $this->as($this->staff)->get('/liff/me')->assertSee('ลืมลงเวลา')->assertSee('0 ครั้ง');
        AttendancePunch::create(['device_sn' => 'ZK1', 'pin' => $this->boss->scan_pin, 'punched_at' => '2026-09-17 08:05:00', 'status' => 0]);
        $this->assertSame(1, TimeAdjustment::forgotCount($this->staff, today()->startOfYear()));   // จุดเข้างานเท่านั้น จุดเลิกงานไม่มีใครสแกน
        $adjust(['work_date' => '2026-09-18', 'points' => ['in'], 'cause' => 'T02']);                // แจ้งเครื่องไม่อ่านติดต่อกันอีกวัน
        $this->assertSame(2, TimeAdjustment::forgotCount($this->staff, today()->startOfYear()));
        $this->as($this->boss)->get('/liff/approve?tab=adjust')->assertSee('เข้าข่ายลืมสแกน');

        // รายการหัก: ยังไม่มีสลิป = รายการที่ตั้งให้หัก · มีสลิป = ยอดฝั่งหักของสลิปล่าสุด ไม่มีเงินเดือน/ยอดสุทธิ
        $this->as($this->staff)->get('/liff/me')->assertSeeInOrder(['รายการหัก', 'ภาษีเงินได้บุคคลธรรมดา', 'ประกันสังคม', 'ขาด-ลา-มาสาย', 'อื่นๆ', 'กองทุน กยศ.'])
            ->assertSee('คิดตอนออกสลิป')->assertDontSee('ประกันผลงาน');
        Payslip::create(['employee_id' => $this->staff->id, 'year' => 2026, 'month' => 8, 'salary' => 43210, 'income' => 43210, 'deduction' => 1250, 'net' => 41960, 'lines' => [
            ['side' => 'income', 'code' => 'salary', 'name' => 'เงินเดือน', 'amount' => 43210, 'note' => null],
            ['side' => 'deduction', 'code' => 'social_insurance', 'name' => 'ประกันสังคม', 'amount' => 750, 'note' => null],
            ['side' => 'deduction', 'code' => 'slf', 'name' => 'กยศ.', 'amount' => 500, 'note' => null],
        ]]);
        $this->as($this->staff)->get('/liff/me')->assertSee('สลิป 8/2569')->assertSee('750.00')->assertSee('กยศ.')->assertSee('1,250.00')->assertDontSee('43,210')->assertDontSee('41,960');
    }

    public function test_my_pages_and_idle_timeout(): void
    {
        AttendanceDay::create(['employee_id' => $this->staff->id, 'work_date' => '2026-09-17', 'day_type' => 'workday', 'status' => 'absent', 'absent_days' => 1]);
        AttendanceDay::create(['employee_id' => $this->boss->id, 'work_date' => '2026-09-17', 'day_type' => 'workday', 'status' => 'late', 'late_minutes' => 77]);

        AttendanceDay::create(['employee_id' => $this->staff->id, 'work_date' => '2026-09-10', 'day_type' => 'workday', 'status' => 'absent', 'absent_days' => 1]);   // เกิน 2 วันทำงาน ยื่นไม่ได้แล้ว ไม่นับ

        $this->as($this->staff)->get('/liff/home')->assertOk()->assertSee('href="'.route('liff.leave').'"', false)->assertDontSee('รายการรอคุณอนุมัติ')
            ->assertSee('กะ 08:00–17:00')->assertSee('ยังยื่นใบบันทึกเวลาได้')->assertSee('1 วัน')->assertDontSee('ใบลาที่รอแนบหลักฐาน')->assertDontSee('ติดต่อฝ่ายบุคคล');
        // ใบลาประเภทที่ต้องมีหลักฐานแต่ยังไม่ได้แนบ (ฝ่ายบุคคลคีย์แทน) + ตั้งช่องทางติดต่อฝ่ายบุคคลแล้ว
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => LeaveType::where('code', '03')->value('id'), 'start_date' => '2026-09-15', 'end_date' => '2026-09-15', 'day_part' => 'full', 'days' => 1]);
        config(['hr.contact_url' => 'tel:021234567']);
        $this->as($this->staff)->get('/liff/home')->assertSee('ใบลาที่รอแนบหลักฐาน')->assertSee('1 ใบ')->assertSee('href="tel:021234567"', false);
        $this->as($this->staff)->get('/liff/me')->assertOk()->assertSee('เกณฑ์ 16 / 21 / 26 วัน');
        $this->as($this->staff)->get('/liff/me/calendar?month=2026-09&day=2026-09-17')->assertOk()->assertSee('ขาดงาน')->assertSee('ยื่นใบบันทึกเวลาของวันนี้');
        $this->as($this->staff)->get('/liff/me/stats')->assertOk()->assertSee('ก.ย.')->assertDontSee('>77<', false);   // เห็นเฉพาะของตัวเอง
        $this->as($this->staff)->get('/liff/me/history')->assertOk();
        $this->as($this->staff)->get('/liff/time')->assertOk();
        $this->as($this->staff)->get('/liff/leave')->assertOk();
        $this->as($this->staff)->get('/liff/time/ot')->assertOk();

        // ไม่ใช้งานเกิน 10 นาที → ต้องยืนยันกับ LINE ใหม่ แล้วกลับมาหน้าเดิม
        $this->withSession(['liff.line_user_id' => $this->staff->line_user_id, 'liff.seen_at' => now()->subMinutes(11)->timestamp])
            ->get('/liff/me/stats')->assertRedirect('/liff?to=%2Fliff%2Fme%2Fstats');
        $this->get('/liff?to=/liff/me/stats')->assertOk()->assertSee('liff\/me\/stats', false);
        $this->get('/liff?to=https://evil.example')->assertOk()->assertDontSee('evil.example');
        $this->get('/liff/idle')->assertOk();
    }

    public function test_news_is_read_and_acknowledged_and_backup_checkin_is_recorded(): void
    {
        $news = Announcement::create(['title' => 'วันหยุดปีใหม่', 'body' => 'หยุด 31 ธ.ค.', 'published_at' => now()->subHour(), 'requires_ack' => true]);
        Announcement::create(['title' => 'ฉบับร่าง', 'body' => 'x']);
        Announcement::create(['title' => 'หมดอายุแล้ว', 'body' => 'x', 'published_at' => now()->subMonth(), 'expires_on' => '2026-09-01']);

        // N31: การ์ด LINE ถึงทุกคนที่ผูก LINE ครั้งเดียว เฉพาะประกาศที่เผยแพร่แล้ว ปุ่มเปิดประกาศนั้น
        $linked = Employee::whereNotNull('line_user_id')->where('status', '!=', 'resigned')->count();
        $this->assertSame($linked, Announcement::notify());
        $this->assertSame(0, Announcement::notify());
        $card = HrNotification::where(['code' => 'N31', 'employee_id' => $this->staff->id])->sole();
        $this->assertStringStartsWith("วันหยุดปีใหม่\nประกาศเมื่อ\t", $card->body);
        $this->assertStringContainsString("การรับทราบ\tต้องกดรับทราบ\nหยุด 31 ธ.ค.", $card->body);
        $this->assertSame("/liff/news/{$news->id}", $card->buttons[0]['path']);

        // ประกาศค้างเรื่องเดียวและเป็นเรื่องล่าสุด: การ์ด "ประกาศล่าสุด" บอกสถานะเอง ไม่ขึ้นซ้ำในรายการต้องติดตาม
        $this->as($this->staff)->get('/liff/home')->assertSee('ประกาศล่าสุด')->assertSee('วันหยุดปีใหม่')->assertSee('รอรับทราบ')->assertDontSee('ประกาศที่ต้องอ่าน')->assertDontSee('หมดอายุแล้ว');
        $old = Announcement::create(['title' => 'ประกาศเก่า', 'body' => 'x', 'published_at' => now()->subDay()]);
        $this->as($this->staff)->get('/liff/home')->assertSee('ประกาศที่ต้องอ่าน')->assertSee('2 เรื่อง');
        $this->as($this->staff)->get("/liff/news/{$old->id}")->assertOk();
        $this->as($this->staff)->get('/liff/news')->assertOk()->assertSee('วันหยุดปีใหม่')->assertDontSee('ฉบับร่าง')->assertDontSee('หมดอายุแล้ว');
        $this->as($this->staff)->get("/liff/news/{$news->id}")->assertOk()->assertSee('หยุด 31 ธ.ค.')->assertDontSee('เปิดเอกสารแนบ');
        // ไฟล์แนบ: ลิงก์มีลายเซ็นเปิดได้โดยไม่ต้องมี session ของ LINE, ไม่มีลายเซ็นเปิดไม่ได้
        Storage::fake('local');
        Storage::disk('local')->put('announcements/memo.pdf', '%PDF-1.4');
        $news->update(['attachment_path' => 'announcements/memo.pdf']);
        $this->as($this->staff)->get("/liff/news/{$news->id}")->assertSee('เปิดเอกสารแนบ');
        $this->get(NewsController::fileUrl($news))->assertOk();
        $this->get("/news-file/{$news->id}")->assertForbidden();
        $this->as($this->staff)->post("/liff/news/{$news->id}/ack")->assertSessionHas('ok');
        $this->assertNotNull($news->reads()->where('employee_id', $this->staff->id)->sole()->acknowledged_at);
        $this->as($this->staff)->get('/liff/home')->assertDontSee('รอรับทราบ');
        $this->as($this->staff)->get('/liff/soon/token')->assertOk()->assertSee('ยังไม่เปิดใช้');

        Storage::fake('local');
        CheckinLocation::create(['name' => 'ไซต์ A', 'latitude' => 13.7563, 'longitude' => 100.5018, 'radius_m' => 100, 'allow_all_employees' => true]);
        $this->as($this->staff)->get('/liff/time/checkin')->assertOk()->assertSee('ไซต์ A')->assertCookie(CheckIn::DEVICE_COOKIE);
        $checkin = fn (float $latitude) => $this->as($this->staff)->withCookie(CheckIn::DEVICE_COOKIE, str_repeat('d', 64))
            ->post('/liff/time/checkin', ['direction' => 'in', 'latitude' => $latitude, 'longitude' => 100.5018, 'accuracy' => 12, 'selfie' => UploadedFile::fake()->image('me.jpg')]);
        $checkin(13.90)->assertSessionHasErrors('direction');                          // นอกรัศมี
        $checkin(13.7563)->assertSessionHas('ok');
        $this->assertSame('gps', AttendancePunch::sole()->source);
    }

    public function test_emergency_ot_needs_employee_consent_and_there_is_no_late_notice(): void
    {
        Carbon::setTestNow('2026-09-18 16:45:00');
        CarbonImmutable::setTestNow('2026-09-18 16:45:00');
        $ot = ['start_time' => '17:00', 'end_time' => '19:00', 'reason' => 'เทคอนกรีต'];

        // เลย 16:30 พนักงานยื่นเองไม่ได้ · หัวหน้าสร้างให้ได้เฉพาะลูกทีม
        $this->as($this->staff)->post('/liff/time/ot', $ot + ['work_date' => '2026-09-18'])->assertSessionHasErrors('work_date');
        $this->as($this->staff)->post('/liff/approve/ot', $ot + ['employee_id' => $this->boss->id])->assertSessionHasErrors('employee_id');
        $this->as($this->boss)->post('/liff/approve/ot', $ot + ['employee_id' => $this->staff->id])->assertSessionHas('ok');
        $request = OtRequest::sole();
        $this->assertSame('consent', $request->status);
        $this->as($this->boss)->get('/liff/approve')->assertOk()->assertDontSee('เทคอนกรีต');   // ยังไม่ใช่คิวอนุมัติ

        $this->as($this->boss)->post("/liff/time/ot/{$request->id}/consent", ['agree' => 1])->assertForbidden();
        $this->as($this->staff)->get('/liff/time')->assertOk()->assertSee('ไม่ยินยอม');
        $this->as($this->staff)->post("/liff/time/ot/{$request->id}/consent", ['agree' => 1])->assertSessionHas('ok');
        $this->assertSame(['approved', $this->boss->id], [$request->refresh()->status, $request->decided_by_employee_id]);

        // ไม่มีเมนูแจ้งมาสาย (ผู้ใช้ตัดออก 9 ธ.ค. 2569)
        $this->as($this->staff)->get('/liff/time')->assertDontSee('แจ้งมาสาย');
        $this->as($this->staff)->get('/liff/time/late')->assertNotFound();
    }

    public function test_welfare_page_shows_loan_limit_without_salary_and_blocks_on_active_warning(): void
    {
        $this->staff->salaries()->create(['effective_date' => '2020-01-01', 'base_salary' => 23456]);

        // อายุงาน 11 ปี: L1 = 30% ไม่เกิน 10,000 · L2 = 150% ไม่เกิน 50,000 ผ่อน 5 งวด
        $this->as($this->staff)->get('/liff/welfare')->assertOk()
            ->assertSee('7,036 บาท')->assertSee('35,184 บาท')->assertSee('5 งวด')->assertSee('ผ่านเงื่อนไขที่ระบบตรวจได้')->assertDontSee('23,456');

        // 12,000 บาท 2 งวด รับเงิน 18 ก.ย.: งวดแรก 30 ก.ย. (12 วัน) งวดสอง 31 ต.ค. (31 วัน) ดอกเบี้ย 5% ต่อปี
        $rows = WelfareLoan::schedule(12000, 2, CarbonImmutable::parse('2026-09-18'));
        $this->assertSame(['2026-09-30', 6000.0, 19.73], [$rows[0]['date']->toDateString(), $rows[0]['principal'], $rows[0]['interest']]);
        $this->assertSame(['2026-10-31', 6000.0, 25.48], [$rows[1]['date']->toDateString(), $rows[1]['principal'], $rows[1]['interest']]);

        // ยื่นกู้ L2 + ผู้ค้ำ 2 คน: ผู้ค้ำไม่ผ่าน (ยังทดลองงาน) ส่งไม่ได้ · เกินวงเงินไม่ได้
        $newbie = tap(Employee::create(['employee_code' => '5', 'scan_pin' => '5', 'first_name' => 'คน5', 'start_date' => '2026-09-01']))->save();
        $loan = ['type' => 'L2', 'purpose' => 'ซ่อมหลังคาบ้านจากพายุ', 'amount' => 20000, 'installments' => 3, 'declare' => 1];
        $this->as($this->staff)->post('/liff/welfare/loan', $loan + ['guarantors' => [$this->boss->id, $newbie->id]])->assertSessionHasErrors('guarantors');
        $this->as($this->staff)->post('/liff/welfare/loan', ['amount' => 40000] + $loan + ['guarantors' => [$this->boss->id, $this->director->id]])->assertSessionHasErrors('amount');
        $this->as($this->staff)->post('/liff/welfare/loan', $loan + ['guarantors' => [$this->boss->id, $this->director->id]])->assertSessionHas('ok');
        $request = LoanRequest::sole();
        $slot = fn (Employee $e) => $request->guarantors()->where('employee_id', $e->id)->value('id');
        $this->as($this->staff)->get('/liff/welfare')->assertSee('รอผู้ค้ำประกัน')->assertSee('กู้ได้ครั้งละ 1 วงเงิน')->assertDontSee('<h2>ขอกู้ยืมเงิน</h2>', false);

        // ผู้ค้ำเห็นในหน้าแรก · ยินยอมต้องรับรองไม่ใช่คู่สมรส · ระหว่างค้ำไปค้ำคนอื่นไม่ได้ (LG3)
        $this->as($this->boss)->get('/liff/home')->assertSee('ขอให้คุณค้ำประกัน');
        $this->as($this->boss)->get('/liff/welfare')->assertSee('20,000 บาท')->assertDontSee('ซ่อมหลังคา');
        $this->as($this->boss)->post("/liff/welfare/guarantor/{$slot($this->boss)}", ['agree' => 1])->assertSessionHasErrors('not_spouse');
        $this->as($this->director)->post("/liff/welfare/guarantor/{$slot($this->boss)}", ['agree' => 1, 'not_spouse' => 1])->assertForbidden();
        $this->as($this->boss)->post("/liff/welfare/guarantor/{$slot($this->boss)}", ['agree' => 1, 'not_spouse' => 1])->assertSessionHas('ok');
        $this->assertFalse(WelfareLoan::guarantorOk($this->boss, $this->director, CarbonImmutable::today()));
        $declined = $slot($this->director);
        $this->as($this->director)->post("/liff/welfare/guarantor/{$declined}", ['agree' => 0]);
        // ปฏิเสธ → ผู้กู้เลือกคนใหม่ → ครบ 2 คน = รอพิจารณา
        $mate = tap(Employee::create(['employee_code' => '6', 'scan_pin' => '6', 'first_name' => 'คน6', 'start_date' => '2015-01-01']))->forceFill(['line_user_id' => 'U'.str_pad('6', 32, '0')]);
        $mate->save();
        PdpaConsent::record($mate, $mate->line_user_id);
        $this->as($this->staff)->post("/liff/welfare/guarantor/{$declined}/replace", ['employee_id' => $mate->id])->assertSessionHas('ok');
        $this->as($mate)->post("/liff/welfare/guarantor/{$declined}", ['agree' => 1, 'not_spouse' => 1]);
        $this->assertSame('pending', $request->refresh()->status);

        $this->actingAs(tap(User::factory()->create())->assignRole('hr'));
        Livewire::test(ListLoanRequests::class)->assertOk()->assertSee(['คน3', '20,000', 'รอพิจารณา', 'ซ่อมหลังคา']);
        $this->as($this->staff)->post("/liff/welfare/loan/{$request->id}/cancel")->assertSessionHas('ok');

        $this->staff->warningLetters()->create(['year' => 2026, 'category' => 'late', 'subject' => 'x', 'sequence' => 1, 'issued_date' => '2026-03-01', 'status' => 'issued']);
        $this->as($this->staff)->get('/liff/welfare')->assertSee('มีหนังสือเตือนที่ยังมีผล')->assertSee('1 มี.ค.');
    }

    public function test_document_request_from_line_to_hr(): void
    {
        $form = ['type' => 'salary', 'purpose' => 'bank', 'copies' => 2, 'language' => 'th'];
        $this->as($this->staff)->get('/liff/me')->assertSee('ขอเอกสาร');
        $this->as($this->staff)->post('/liff/me/documents', ['purpose' => 'other'] + $form)->assertSessionHasErrors('purpose_note');
        $this->as($this->staff)->post('/liff/me/documents', $form)->assertSessionHas('ok');
        $first = DocumentRequest::sole();
        $this->assertSame('2026-09-29', $first->dueDate()->toDateString());   // ยื่นศุกร์ 18 → 7 วันทำการ จ.–ศ.
        $this->as($this->staff)->post('/liff/me/documents', $form)->assertSessionHasErrors('type');            // เดือนละ 1 ครั้งต่อชนิด
        $this->as($this->staff)->post('/liff/me/documents', ['type' => 'employment'] + $form)->assertSessionHas('ok');

        // ยกเลิกเองได้ก่อน HR รับ และไม่นับโควตา
        $second = DocumentRequest::where('type', 'employment')->sole();
        $this->as($this->boss)->post("/liff/me/documents/{$second->id}/cancel")->assertForbidden();
        $this->as($this->staff)->post("/liff/me/documents/{$second->id}/cancel")->assertSessionHas('ok');
        $this->as($this->staff)->post('/liff/me/documents', ['type' => 'employment'] + $form)->assertSessionHas('ok');

        $this->actingAs(tap(User::factory()->create())->assignRole('hr_officer'));
        $this->assertSame('2', DocumentRequestResource::getNavigationBadge());
        Livewire::test(ListDocumentRequests::class)->assertOk()->assertSee(['คน3', 'หนังสือรับรองเงินเดือน', $first->number()])
            ->callTableAction('accept', $first)
            ->callTableAction('sent', $first->refresh());
        $this->assertSame('sent', $first->refresh()->status);
        $this->as($this->staff)->post("/liff/me/documents/{$first->id}/cancel")->assertForbidden();

        $third = DocumentRequest::where('type', 'employment')->where('status', 'submitted')->sole();
        Livewire::test(ListDocumentRequests::class)->callTableAction('reject', $third, data: ['reason' => 'ยังไม่ผ่านทดลองงาน']);
        $messages = HrNotification::where('code', 'DOC')->orderBy('id')->get();
        $this->assertSame([$this->staff->id], $messages->pluck('employee_id')->unique()->values()->all());   // เหตุผลถึงผู้ยื่นคนเดียว
        $this->assertSame(['green', 'green', 'yellow'], $messages->map->tone()->all());
        $this->assertStringContainsString('ยังไม่ผ่านทดลองงาน', $messages->last()->body);
        $this->as($this->staff)->get('/liff/me/documents')->assertSee(['ส่งเอกสารแล้ว', 'ปฏิเสธ', 'เหตุผล: ยังไม่ผ่านทดลองงาน']);

        $this->actingAs(tap(User::factory()->create())->assignRole('manager'));
        $this->assertFalse(DocumentRequestResource::canViewAny());
    }
}
