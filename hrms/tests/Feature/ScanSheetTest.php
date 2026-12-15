<?php

namespace Tests\Feature;

use App\Filament\Pages\AttendanceTimeline;
use App\Models\AttendanceCycleSummary;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceProcessor;
use App\Services\ScanSheet;
use App\Support\HrRules;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScanSheetTest extends TestCase
{
    use RefreshDatabase;

    private Employee $staff;

    private Employee $other;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 10:00:00');
        CarbonImmutable::setTestNow('2026-11-30 10:00:00');
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);
        Shift::create(['code' => 'D', 'name' => 'ปกติ', 'start_time' => '08:00', 'end_time' => '17:00', 'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $department = Department::create(['code' => 'D003', 'name' => 'ต้นทุน', 'type' => 'office']);
        $this->staff = Employee::create(['employee_code' => '60001', 'scan_pin' => '60001', 'first_name' => 'สมชาย', 'nickname' => 'ต้น', 'department_id' => $department->id, 'start_date' => '2020-01-01']);
        // คนที่สแกนครบทุกวัน — ทำให้วันนั้น "มีข้อมูลครบวัน"
        $this->other = Employee::create(['employee_code' => '60002', 'scan_pin' => '60002', 'first_name' => 'วิภา', 'department_id' => $department->id, 'start_date' => '2020-01-01']);
        $this->hr = User::factory()->create();
        $this->hr->assignRole('hr');
    }

    private function scan(string $date, string $times, string $pin = '60001'): void
    {
        foreach (explode(' ', $times) as $time) {
            AttendancePunch::firstOrCreate(['device_sn' => 'T', 'pin' => $pin, 'punched_at' => "{$date} {$time}:00"]);
        }
    }

    /** ผลของ $this->staff ในวันนั้น */
    private function day(string $date): array
    {
        $this->scan($date, '07:50 12:01 12:58 17:02', '60002');
        $at = CarbonImmutable::parse($date);

        return app(ScanSheet::class)->rows($this->hr, $at, $at, null, $this->staff->id)->first()['days'][$date];
    }

    private function leave(string $date, string $part, float $days, string $status = 'approved'): void
    {
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => LeaveType::where('code', '11')->value('id'), 'start_date' => $date, 'end_date' => $date, 'day_part' => $part, 'days' => $days])
            ->forceFill(['status' => $status])->saveQuietly();
    }

    public function test_normal_day_fills_four_columns_and_has_no_issue(): void
    {
        $this->scan('2026-11-27', '07:58 12:01 12:57 17:05');
        $d = $this->day('2026-11-27');
        $this->assertSame(['07:58', '12:01', '12:57', '17:05'], [$d['in'], $d['lunch_out'], $d['lunch_in'], $d['out']]);
        $this->assertSame(['ok', [], 0, null], [$d['status'], $d['flags'], $d['ot'], $d['ot_state']]);
    }

    public function test_late_missing_and_lunch_rules(): void
    {
        $this->scan('2026-11-24', '09:01 17:00');                // สาย + ไม่สแกนพัก → พักไม่นับเป็นต้องตาม
        $d = $this->day('2026-11-24');
        $this->assertSame([['late'], 61, true], [$d['flags'], $d['late'], $d['lunch_missing']]);

        $this->scan('2026-11-25', '07:56 12:02 12:56');          // ลืมสแกนออก
        $d = $this->day('2026-11-25');
        $this->assertSame([['part'], 'ขาดสแกนออก', null], [$d['flags'], $d['text'], $d['out']]);

        $this->scan('2026-11-26', '12:04 12:13 17:09');          // ลืมสแกนเข้า: คู่แรกคือพักเที่ยง
        $d = $this->day('2026-11-26');
        $this->assertSame([['part'], 'ขาดสแกนเข้า', '12:04', 0], [$d['flags'], $d['text'], $d['lunch_out'], $d['late']]);

        $this->scan('2026-11-27', '07:55 12:00 12:50 15:30');    // ออกก่อน
        $this->assertSame([['early'], 'ออกก่อน 90 นาที'], [($d = $this->day('2026-11-27'))['flags'], $d['text']]);

        $this->assertSame([['none'], 'ไม่มีสแกน'], [($d = $this->day('2026-11-28'))['flags'], $d['text']]);
    }

    public function test_ot_counts_from_shift_end_without_rounding_and_needs_one_hour(): void
    {
        $this->scan('2026-11-24', '07:55 12:00 12:50 17:03 18:05');
        $d = $this->day('2026-11-24');
        $this->assertSame([65, '18:05', '17:03', 'missing', 'ok'], [$d['ot'], $d['ot_until'], $d['out'], $d['ot_state'], $d['status']]);

        $this->scan('2026-11-25', '07:55 12:00 12:50 17:59');    // 59 นาที ไม่ถึงขั้นต่ำ
        $this->assertSame([0, null], [($d = $this->day('2026-11-25'))['ot'], $d['ot_state']]);

        // ใบขอที่อนุมัติ: นาที = ช่วงที่ขอ ∩ เวลาที่สแกน
        $this->scan('2026-11-26', '07:55 12:00 12:50 17:03 19:30');
        OtRequest::create(['employee_id' => $this->staff->id, 'work_date' => '2026-11-26', 'start_time' => '17:00', 'end_time' => '19:00', 'rate' => 1.5, 'requested_minutes' => 120])->forceFill(['status' => 'approved'])->saveQuietly();
        $this->assertSame([150, 'approved', 120], [($d = $this->day('2026-11-26'))['ot'], $d['ot_state'], $d['ot_approved']]);

        // ข้ามเที่ยงคืน: สแกน 00:30 เป็นเลิกงานของวันก่อน ไม่ใช่เข้างานของวันถัดไป
        $this->scan('2026-11-27', '07:55 12:00 12:50 17:05');
        $this->scan('2026-11-28', '00:30');
        $this->assertSame([450, '00:30'], [($d = $this->day('2026-11-27'))['ot'], $d['ot_until']]);
        $this->assertSame(['none'], $this->day('2026-11-28')['flags']);

        // ค่าขั้นต่ำปรับได้
        app(HrRules::class)->save(['ot_scan_min_minutes' => 30]);
        $this->assertSame(59, $this->day('2026-11-25')['ot']);
    }

    public function test_department_that_does_not_scan_is_never_late_or_missing(): void
    {
        // กะ "ไม่ต้องลงเวลา" ไม่มีผล — ดูที่หน่วยงานอย่างเดียว
        $this->scan('2026-11-23', '07:55 17:01');
        $this->staff->update(['shift_id' => Shift::create(['code' => 'N', 'name' => 'ไม่ต้องลงเวลา', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'requires_scan' => false])->id]);
        $this->assertSame('none', $this->day('2026-11-24')['status']);

        $this->staff->department->update(['requires_scan' => false]);
        $this->staff->refresh();
        $d = $this->day('2026-11-24');
        $this->assertSame(['off', 'ไม่ต้องสแกน', [], 0], [$d['status'], $d['text'], $d['flags'], $d['late']]);
        $this->scan('2026-11-25', '09:40 17:05');
        $d = $this->day('2026-11-25');
        $this->assertSame(['ok', 'ไม่ต้องสแกน', []], [$d['status'], $d['text'], $d['flags']]);

        // ยกเว้นรายคน: หน่วยงานต้องสแกน แต่คนนี้ไม่ต้อง
        $this->staff->department->update(['requires_scan' => true]);
        $this->assertSame('none', $this->day('2026-11-24')['status']);
        $this->staff->update(['scan_exempt' => true]);
        $this->assertSame(['off', 'ไม่ต้องสแกน'], [($d = $this->day('2026-11-24'))['status'], $d['text']]);
        $this->assertSame('present', app(AttendanceProcessor::class)->processDay($this->staff->fresh(), CarbonImmutable::parse('2026-11-24'))->status);
    }

    public function test_off_days_leave_and_never_scanned(): void
    {
        Holiday::create(['date' => '2026-11-27', 'name' => 'วันหยุดบริษัท']);
        $this->scan('2026-11-27', '08:30 20:00');
        $d = $this->day('2026-11-27');
        $this->assertSame(['offwork', 'มาวันหยุด (วันหยุดบริษัท)', [], 0], [$d['status'], $d['text'], $d['flags'], $d['ot']]);
        $this->assertSame('off', $this->day('2026-11-29')['status']); // อาทิตย์

        $this->leave('2026-11-24', 'full', 1);
        $this->assertSame(['leave', [], 1.0], [($d = $this->day('2026-11-24'))['status'], $d['flags'], $d['leave_days']]);

        // ลาครึ่งวันที่ระบุ "เช้า" แต่มาทำงานช่วงเช้า → ไม่ถือว่าขาดสแกนออก
        $this->leave('2026-11-25', 'am', 0.5);
        $this->scan('2026-11-25', '07:50 12:02');
        $this->assertSame([], $this->day('2026-11-25')['flags']);

        // ลา 1 ชม. หักล้างสาย 60 จาก 75 นาที
        $this->leave('2026-11-26', 'hour', 0.125);
        $this->scan('2026-11-26', '09:15 12:01 12:55 17:01');
        $this->assertSame(15, $this->day('2026-11-26')['late']);

        // ไม่มีสแกนเลยเกิน 30 วัน = ไม่ได้ใช้เครื่องสแกน ไม่นับเป็นต้องตาม
        AttendancePunch::where('pin', '60001')->delete();
        $this->assertSame(['unused', []], [($d = $this->day('2026-11-28'))['status'], $d['flags']]);
    }

    public function test_partial_day_and_day_without_data(): void
    {
        // วันนี้: ยังไม่ตัดสินว่าขาดสแกนออก
        $this->scan('2026-11-30', '07:51');
        $this->assertSame(['ok', 'เข้างานแล้ว', false], [($d = $this->day('2026-11-30'))['status'], $d['text'], $d['out_missing']]);

        // วันที่ไม่มีสแกนทั้งบริษัท = ยังไม่มีข้อมูล ไม่ใช่ "ไม่มีสแกน"
        AttendancePunch::query()->delete();
        $at = CarbonImmutable::parse('2026-11-30');
        $this->assertSame('nodata', app(ScanSheet::class)->rows($this->hr, $at, $at, null, $this->staff->id)->first()['days']['2026-11-30']['status']);
    }

    public function test_cycle_uses_26_to_25_for_time_and_calendar_month_for_ot(): void
    {
        $this->scan('2026-10-30', '08:10 12:00 12:50 17:00 19:00');   // ในรอบ พ.ย. แต่ OT เป็นของเดือน ต.ค.
        $this->scan('2026-11-10', '08:05 12:00 12:50 17:00 18:30');
        $this->scan('2026-11-27', '08:40 12:00 12:50 17:00 18:00');   // เลยรอบ (26+) แต่ OT เป็นของเดือน พ.ย.
        foreach (['2026-10-30', '2026-11-10', '2026-11-27'] as $date) {
            $this->scan($date, '07:50 12:01 12:58 17:02', '60002');
        }
        $sum = fn () => app(ScanSheet::class)->cycle($this->hr, 2026, 11, null, $this->staff->id)->first()['sum'];

        $this->assertSame([2, 15, 2, 'scan'], [$sum()['late_count'], $sum()['late'], $sum()['came'], $sum()['late_source']]);
        $this->assertSame([150, 2, 2], [$sum()['ot'], $sum()['ot_days'], $sum()['ot_unrequested']]);

        AttendanceCycleSummary::create(['employee_id' => $this->staff->id, 'year' => 2026, 'month' => 11, 'from_date' => '2026-10-26', 'to_date' => '2026-11-25', 'late_count' => 1, 'late_minutes' => 9]);
        $this->assertSame([9, 'legacyhr'], [$sum()['late'], $sum()['late_source']]);
    }

    public function test_page_tabs_person_and_scope(): void
    {
        $this->scan('2026-11-26', '09:01 12:00 12:50 17:03 18:05');
        $this->scan('2026-11-26', '07:50 12:01 12:58 17:02', '60002');
        $outsider = Employee::create(['employee_code' => '70001', 'scan_pin' => '70001', 'first_name' => 'คนนอกทีม']);
        $this->scan('2026-11-26', '07:50 17:02', '70001');

        $this->actingAs($this->hr);
        Livewire::withQueryParams(['date' => '2026-11-26'])->test(AttendanceTimeline::class)
            ->assertSee('D003 ต้นทุน')->assertSee('สมชาย')->assertSee('61 นาที')->assertSee('1:05')->assertSee('ไม่มีใบขอ')->assertSee('คนนอกทีม')
            ->set('tab', 'late')->assertSee('สมชาย')->assertDontSee('วิภา')
            ->set('tab', 'ot')->assertSee('สมชาย')->assertDontSee('วิภา')
            ->call('openPerson', $this->staff->id)->assertSet('period', '2026-12')->assertSee('สมชาย (ต้น)')->assertSee('กะ 08:00–17:00')
            ->call('openDay', '2026-11-26')->assertSet('person', '')->assertSet('date', '2026-11-26')
            ->call('setMode', 'cycle')->assertSet('period', '2026-12')->assertSee('ต้องตรวจ')
            ->set('period', '2027-06')
            ->tap(fn ($page) => $this->assertSame('2026-12', $page->instance()->periodStart()->format('Y-m'))); // ไม่เลยงวดปัจจุบัน

        // หัวหน้าเห็นเฉพาะทีม และเปิดรายคนของคนนอกทีมไม่ได้
        $this->staff->update(['manager_id' => $this->other->id]);
        $manager = User::factory()->create(['employee_id' => $this->other->id]);
        $manager->assignRole('manager');
        $this->actingAs($manager);
        Livewire::withQueryParams(['date' => '2026-11-26'])->test(AttendanceTimeline::class)
            ->assertSee('สมชาย')->assertDontSee('คนนอกทีม')
            ->call('openPerson', $outsider->id)->assertDontSee('คนนอกทีม')->assertSee('ไม่พบพนักงานในความดูแลของคุณ');
    }
}
