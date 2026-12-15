<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\ScanCheck;
use App\Models\Shift;
use App\Services\AttendanceProcessor;
use App\Support\HrRules;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceProcessorTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-09-18 10:00:00'); // ศุกร์
        Carbon::setTestNow('2026-09-18 10:00:00');

        $this->shift = Shift::create([
            'code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true,
        ]);
        $this->employee = Employee::create(['employee_code' => '65005', 'scan_pin' => '65005', 'first_name' => 'ทดสอบ']);
    }

    private function punch(string ...$times): void
    {
        foreach ($times as $time) {
            AttendancePunch::create(['device_sn' => 'T', 'pin' => '65005', 'punched_at' => $time]);
        }
    }

    private function process(string $date): ?AttendanceDay
    {
        return app(AttendanceProcessor::class)->processDay($this->employee->fresh(), CarbonImmutable::parse($date));
    }

    public function test_normal_day(): void
    {
        $this->punch('2026-09-16 07:52:00', '2026-09-16 12:01:00', '2026-09-16 12:58:00', '2026-09-16 17:05:00');

        $day = $this->process('2026-09-16');

        $this->assertSame('present', $day->status);
        $this->assertSame('2026-09-16 07:52:00', $day->first_in->format('Y-m-d H:i:s'));
        $this->assertSame('2026-09-16 17:05:00', $day->last_out->format('Y-m-d H:i:s'));
        $this->assertSame(0, $day->late_minutes);
        $this->assertSame(480, $day->worked_minutes); // 08:00–17:00 หักพัก 1 ชม.
        $this->assertSame(0.0, $day->absent_days);
    }

    public function test_late_and_early_leave(): void
    {
        $this->punch('2026-09-16 08:17:00', '2026-09-16 12:00:00', '2026-09-16 13:00:00', '2026-09-16 16:30:00');

        $day = $this->process('2026-09-16');

        $this->assertSame('late', $day->status);
        $this->assertSame(17, $day->late_minutes);
        $this->assertSame(30, $day->early_leave_minutes);
        $this->assertSame(480 - 17 - 30, $day->worked_minutes);
    }

    public function test_grace_period(): void
    {
        $this->shift->update(['late_grace_minutes' => 10]);
        $this->punch('2026-09-16 08:09:00', '2026-09-16 17:00:00', '2026-09-17 08:11:00', '2026-09-17 17:00:00'); // สายนับได้แม้ขาดสแกนพัก

        $this->assertSame(0, $this->process('2026-09-16')->late_minutes);
        $this->assertSame(11, $this->process('2026-09-17')->late_minutes); // เกิน grace นับจากเวลาเข้ากะ
    }

    public function test_single_punch_is_incomplete_half_day_absent(): void
    {
        $this->punch('2026-09-16 07:55:00', '2026-09-16 07:55:40'); // สแกนซ้ำใน 1 นาที = ครั้งเดียว

        $day = $this->process('2026-09-16');

        $this->assertSame('incomplete', $day->status);
        $this->assertSame(1, $day->punch_count);
        $this->assertSame(0.5, $day->absent_days);
    }

    public function test_no_punch_is_absent_but_not_on_weekly_off_or_holiday(): void
    {
        Holiday::create(['date' => '2026-09-15', 'name' => 'วันหยุดทดสอบ']);

        $this->assertSame('absent', $this->process('2026-09-16')->status);
        $this->assertSame(1.0, $this->process('2026-09-16')->absent_days);
        $this->assertSame('holiday', $this->process('2026-09-15')->status);
        $this->assertSame('off', $this->process('2026-09-13')->status); // อาทิตย์
        $this->assertSame(0.0, $this->process('2026-09-13')->absent_days);
    }

    public function test_today_is_pending_until_second_punch(): void
    {
        $this->assertSame('pending', $this->process('2026-09-18')->status);

        $this->punch('2026-09-18 08:05:00');
        $day = $this->process('2026-09-18');

        $this->assertSame('pending', $day->status);
        $this->assertSame(5, $day->late_minutes);
        $this->assertSame(0.0, $day->absent_days);
    }

    public function test_skips_outside_employment_locked_days_and_future(): void
    {
        $this->employee->update(['start_date' => '2026-09-16']);
        $this->assertNull($this->process('2026-09-15'));

        $day = $this->process('2026-09-16');
        $day->update(['is_locked' => true, 'status' => 'present']);
        $this->assertNull($this->process('2026-09-16'));
        $this->assertSame('present', $day->fresh()->status);

        $count = app(AttendanceProcessor::class)->processRange(CarbonImmutable::parse('2026-09-17'), CarbonImmutable::parse('2026-09-30'));
        $this->assertSame(2, $count); // 17, 18 เท่านั้น — ไม่คำนวณอนาคต
    }

    public function test_command_runs(): void
    {
        $this->punch('2026-09-17 08:00:00', '2026-09-17 12:00:00', '2026-09-17 13:00:00', '2026-09-17 17:00:00');

        $this->artisan('hr:process-attendance')->assertSuccessful();

        $this->assertSame('present', AttendanceDay::whereDate('work_date', '2026-09-17')->first()->status);
    }

    public function test_missing_either_lunch_scan_is_half_day_absent(): void
    {
        $this->punch('2026-09-14 08:00:00', '2026-09-14 17:00:00');                          // ไม่สแกนพักเลย
        $this->punch('2026-09-15 08:00:00', '2026-09-15 12:02:00', '2026-09-15 17:00:00');   // ขาดกลับเข้า
        $this->punch('2026-09-16 08:00:00', '2026-09-16 13:01:00', '2026-09-16 17:00:00');   // ขาดออกพัก

        foreach (['2026-09-14', '2026-09-15', '2026-09-16'] as $date) {
            $day = $this->process($date);
            $this->assertSame(['incomplete', 0.5], [$day->status, $day->absent_days], $date);
        }

        ScanCheck::create(['employee_id' => $this->employee->id, 'work_date' => '2026-09-15', 'rule' => 'S3', 'punched_at' => '2026-09-15 12:02:00', 'status' => 'yes']);
        $this->assertSame('present', $this->process('2026-09-15')->status); // ยืนยันว่าอยู่ในที่ทำงานช่วงพัก (S3) = นับครบ

        LeaveRequest::create(['employee_id' => $this->employee->id, 'leave_type_id' => LeaveType::create(['code' => '01', 'name' => 'ลากิจ'])->id,
            'start_date' => '2026-09-16', 'end_date' => '2026-09-16', 'day_part' => 'am', 'days' => 0.5])->forceFill(['status' => 'approved'])->save();
        $this->assertSame(0.0, $this->process('2026-09-16')->absent_days); // ลาครึ่งวันไม่ตรวจสแกนพัก

        app(HrRules::class)->save(['lunch_scan_required' => false]);
        $this->assertSame('present', $this->process('2026-09-14')->status);
    }
}
