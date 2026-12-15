<?php

namespace Tests\Feature;

use App\Filament\Pages\CompanyRules;
use App\Filament\Pages\DisciplineReport;
use App\Filament\Resources\WarningLetters\Pages\ListWarningLetters;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\HrSetting;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OtRequest;
use App\Models\PayPeriod;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Models\WarningLetter;
use App\Services\AttendanceSummary;
use App\Services\BonusService;
use App\Services\LateService;
use App\Services\LeaveService;
use App\Services\OtPayService;
use App\Support\HrRules;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\LeaveTypeSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Tests\TestCase;

/** กฎบริษัท: รอบ 26–25, สายสะสม/ใบเตือน/หักสาย, เพดาน OT, หักโบนัส, ประเภทลาตามระเบียบ */
class CompanyRulesTest extends TestCase
{
    use RefreshDatabase;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 10:00:00');
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        $this->seed([RolePermissionSeeder::class, LeaveTypeSeeder::class]);

        Shift::create([
            'code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true,
        ]);
        $this->staff = Employee::create(['employee_code' => 'S1', 'scan_pin' => '2', 'first_name' => 'ลูกทีม', 'start_date' => '2020-06-01']);
    }

    private function user(?Employee $employee, string $role): User
    {
        $user = User::factory()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);

        return $user;
    }

    private function late(string $date, int $minutes, ?Employee $employee = null): void
    {
        AttendanceDay::create([
            'employee_id' => ($employee ?? $this->staff)->id, 'work_date' => $date, 'day_type' => 'workday',
            'status' => 'late', 'late_minutes' => $minutes, 'punch_count' => 2,
        ]);
    }

    private function type(string $code): LeaveType
    {
        return LeaveType::where('code', $code)->firstOrFail();
    }

    public function test_cycle_is_26_to_25_and_follows_the_cutoff_setting(): void
    {
        $rules = app(HrRules::class);

        [$from, $to] = $rules->cycle(2026, 9);
        $this->assertSame(['2026-08-26', '2026-09-25'], [$from->toDateString(), $to->toDateString()]);
        [$from, $to] = $rules->cycle(2027, 1);                                   // ข้ามปี
        $this->assertSame(['2026-12-26', '2027-01-25'], [$from->toDateString(), $to->toDateString()]);

        $this->assertSame([2026, 9], $rules->cycleOf(CarbonImmutable::parse('2026-09-25')));
        $this->assertSame([2026, 10], $rules->cycleOf(CarbonImmutable::parse('2026-09-26')));
        $this->assertSame([2027, 1], $rules->cycleOf(CarbonImmutable::parse('2026-12-26')));

        $rules->save(['cutoff_day' => 0]);                                       // เดือนปฏิทิน
        [$from, $to] = $rules->cycle(2026, 2);
        $this->assertSame(['2026-02-01', '2026-02-28'], [$from->toDateString(), $to->toDateString()]);
        $this->assertSame([2026, 9], $rules->cycleOf(CarbonImmutable::parse('2026-09-30')));

        $rules->save(['cutoff_day' => 25]);                                      // กลับค่าเอกสาร = ลบ override
        $this->assertDatabaseMissing('hr_settings', ['key' => 'cutoff_day']);
    }

    public function test_rules_take_effect_from_their_date(): void
    {
        $rules = app(HrRules::class);                                     // วันนี้ 1 ธ.ค. 2026
        $on = fn (string $date) => $rules->get('late_grace_minutes', CarbonImmutable::parse($date));

        $rules->save(['late_grace_minutes' => 20], '2027-01-01');
        $this->assertSame([30, 30, 20], [HrRules::value('late_grace_minutes'), $on('2026-12-31'), $on('2027-01-01')]);

        $rules->save(['late_grace_minutes' => 45]);                       // แก้ค่าที่ใช้อยู่ตอนนี้ — ค่าที่ตั้งล่วงหน้าไม่ถูกแตะ
        $this->assertSame([45, 20], [HrRules::value('late_grace_minutes'), $on('2027-06-01')]);

        $rules->save(['late_grace_minutes' => 45], '2027-01-01');         // เท่ากับค่าก่อนวันนั้น = ไม่ต้องมีแถวของวันนั้น
        $this->assertSame([45, 1], [$on('2027-06-01'), HrSetting::where('key', 'late_grace_minutes')->count()]);
    }

    public function test_late_deduction_matches_the_payroll_document_example(): void
    {
        // เอกสารการทำเงินเดือน 4.2.1: เงินเดือน 12,000 สายรวม 45 นาที → หักจริง 15 นาที = 12.5 → 13 บาท
        $this->staff->salaries()->create(['effective_date' => '2026-01-01', 'base_salary' => 12000]);
        $this->late('2026-08-27', 20);   // รอบ ก.ย. (26 ส.ค. – 25 ก.ย.)
        $this->late('2026-09-10', 25);
        $this->late('2026-09-26', 40);   // รอบ ต.ค. — ไม่นับรวม

        $deduction = app(LateService::class)->deduction($this->staff, 2026, 9);
        $this->assertSame(['late' => 45, 'minutes' => 15, 'amount' => 13.0], $deduction);

        // สายไม่เกิน 30 นาทีต่อรอบ = ไม่หัก
        $this->assertSame(0, app(LateService::class)->deduction($this->staff, 2026, 11)['minutes']);

        // ไม่มีเงินเดือนในระบบ → ไม่เดาตัวเลข
        $other = Employee::create(['employee_code' => 'S2', 'first_name' => 'ไม่มีเงินเดือน']);
        $this->late('2026-09-10', 50, $other);
        $this->assertNull(app(LateService::class)->deduction($other, 2026, 9)['amount']);

        // รายงานสรุปเวลา (HR เห็น) มีนาทีที่เกินอนุโลม แต่ไม่มีจำนวนเงิน
        [$from, $to] = app(HrRules::class)->cycle(2026, 9);
        $row = app(AttendanceSummary::class)->rows($this->user(null, 'hr'), $from, $to)->firstWhere('employee_code', 'S1');
        $this->assertSame(45, $row['late_minutes']);
        $this->assertSame(15, $row['late_excess_minutes']);
    }

    public function test_accumulated_late_minutes_propose_warning_letters(): void
    {
        $late = app(LateService::class);
        // ก.พ. สาย 70 (เกิน 40) · มี.ค. สาย 85 (เกิน 55) → สะสม 95 = ใบเตือน 1 · เม.ย. สาย 20 (ไม่เกิน)
        $this->late('2026-02-05', 70);
        $this->late('2026-03-05', 85);
        $this->late('2026-04-05', 20);

        $summary = $late->yearSummary($late->yearMatrix(2026)[$this->staff->id]);
        $this->assertSame([2 => 40, 3 => 55, 4 => 0], $summary['excess']);
        $this->assertSame(95, $summary['accumulated']);
        $this->assertSame(1, $summary['level']);

        $this->assertSame(1, $late->syncWarnings(2026));
        $letter = WarningLetter::sole();
        $this->assertSame(['late', 1, 'pending', true, 95], [$letter->category, $letter->sequence, $letter->status, $letter->is_auto, $letter->late_minutes]);
        $this->assertSame(0, $late->syncWarnings(2026));                         // รันซ้ำไม่ออกซ้ำ

        // สะสมถึง 275 → เสนอครั้งที่ 2 และ 3; ใบที่ HR ยกเลิกไม่ถูกเสนอใหม่
        $letter->update(['status' => 'cancelled']);
        $this->late('2026-05-05', 210);
        $this->assertSame(2, $late->syncWarnings(2026));
        $this->assertSame([1, 2, 3], WarningLetter::orderBy('sequence')->pluck('sequence')->all());
        $this->assertSame(3, $late->level(275));
        $this->assertSame(WarningLetter::LATE_SERIOUS, $late->level(360));
    }

    public function test_ot_pay_uses_capped_base_and_group_ceiling(): void
    {
        $service = app(OtPayService::class);
        $this->staff->salaries()->create(['effective_date' => '2026-01-01', 'base_salary' => 40000]);
        // พ.ย. 2026: OT x1.5 รวม 60 ชม. + OT วันหยุด x2 8 ชม. (รายเดือนจ่ายจริง 1 เท่า)
        foreach ([['2026-11-10', 1.5, 3600], ['2026-11-15', 2.0, 480]] as [$date, $rate, $minutes]) {
            OtRequest::create(['employee_id' => $this->staff->id, 'work_date' => $date, 'start_time' => '17:30', 'end_time' => '20:30', 'rate' => $rate, 'requested_minutes' => $minutes])
                ->forceFill(['status' => 'approved', 'actual_minutes' => $minutes])->save();
        }
        // ธ.ค. ไม่นับรวมเดือน พ.ย.
        OtRequest::create(['employee_id' => $this->staff->id, 'work_date' => '2026-12-01', 'start_time' => '17:30', 'end_time' => '18:30', 'rate' => 1.5, 'requested_minutes' => 60])
            ->forceFill(['status' => 'approved', 'actual_minutes' => 60])->save();

        // ฐาน 30,000 → 125 บาท/ชม. → (60×1.5 + 8×1) × 125 = 12,250 · เพดานทั่วไป 45,000 − 40,000 = 5,000
        $row = $service->rows($this->user(null, 'payroll'), 2026, 11)->sole();
        $this->assertSame([125.0, 12250.0, 5000.0, 5000.0, 7250.0], [$row['hourly'], $row['amount'], $row['cap'], $row['payable'], $row['cut']]);
        $this->assertSame(60.0, $row['hours']['1.5']);

        $this->staff->update(['ot_cap_group' => 'senior']);                     // 48,000 − 40,000
        $this->assertSame(8000.0, $service->rows($this->user(null, 'payroll'), 2026, 11)->sole()['payable']);

        $this->staff->update(['ot_cap_amount' => 3000]);                        // เพดานเฉพาะคน
        $row = $service->rows($this->user(null, 'payroll'), 2026, 11)->sole();
        $this->assertSame([3000.0, 'เพดานเฉพาะคน'], [$row['payable'], $row['group']]);

        // เงินเดือนต่ำกว่าฐาน: ใช้เงินเดือนจริง และ OT น้อยกว่าเพดาน = จ่ายเต็ม
        $junior = Employee::create(['employee_code' => 'J1', 'first_name' => 'จูเนียร์']);
        $junior->salaries()->create(['effective_date' => '2026-01-01', 'base_salary' => 12000]);
        OtRequest::create(['employee_id' => $junior->id, 'work_date' => '2026-11-10', 'start_time' => '17:30', 'end_time' => '19:30', 'rate' => 1.5, 'requested_minutes' => 120])
            ->forceFill(['status' => 'approved', 'actual_minutes' => 120])->save();
        $row = $service->rows($this->user(null, 'payroll'), 2026, 11)->firstWhere('employee_code', 'J1');
        $this->assertSame([50.0, 150.0, 150.0, 0.0], [$row['hourly'], $row['amount'], $row['payable'], $row['cut']]);
    }

    public function test_bonus_deductions_follow_the_2569_memo(): void
    {
        $bonus = app(BonusService::class);
        $letter = fn (string $category, ?string $subject = null, ?int $sequence = null, string $kind = 'written') => new WarningLetter(compact('category', 'subject', 'sequence', 'kind'));

        // 1) มาสาย: ใช้ค่าของครั้งสูงสุด
        $this->assertSame(0.05, $bonus->evaluate(collect([$letter('late', null, 1)]), 0, 0, 0)['late_months']);
        $this->assertSame(0.25, $bonus->evaluate(collect([$letter('late', null, 1), $letter('late', null, 3)]), 0, 0, 0)['late_months']);
        $this->assertSame(0.1, $bonus->evaluate(collect(), 200, 0, 0)['late_months']);          // ยังไม่ออกใบ แต่นาทีถึงเกณฑ์ครั้งที่ 2
        $this->assertTrue($bonus->evaluate(collect(), 361, 0, 0)['void']);

        // 2) ใบเตือนเรื่องอื่น: เรื่องละ 15%, เรื่องเดียวกันครั้งที่ 2 เพิ่มอีก 20% (รวม 35%), ครั้งที่ 3 ไม่พิจารณา
        $this->assertSame(15.0, $bonus->evaluate(collect([$letter('absence', 'ขาดงาน')]), 0, 0, 0)['percent']);
        $this->assertSame(35.0, $bonus->evaluate(collect([$letter('absence', 'ขาดงาน'), $letter('absence', 'ขาดงาน')]), 0, 0, 0)['percent']);
        $this->assertSame(50.0, $bonus->evaluate(collect([$letter('absence', 'ขาดงาน'), $letter('absence', 'ขาดงาน'), $letter('negligence', 'ทำของเสียหาย')]), 0, 0, 0)['percent']);
        $this->assertTrue($bonus->evaluate(collect([$letter('absence', 'ขาดงาน'), $letter('absence', 'ขาดงาน'), $letter('absence', 'ขาดงาน')]), 0, 0, 0)['void']);

        // 3) วันลารวม 16–20 / 21–25 / 26–30
        $this->assertSame(0.0, $bonus->evaluate(collect(), 0, 15.5, 0)['leave_months']);
        $this->assertSame(0.1, $bonus->evaluate(collect(), 0, 16, 0)['leave_months']);
        $this->assertSame(0.25, $bonus->evaluate(collect(), 0, 22, 0)['leave_months']);
        $this->assertSame(0.5, $bonus->evaluate(collect(), 0, 30, 0)['leave_months']);

        // 4) ลากิจไม่รับเงินเกิน 5 วัน
        $this->assertFalse($bonus->evaluate(collect(), 0, 5, 5)['void']);
        $this->assertTrue($bonus->evaluate(collect(), 0, 6, 6)['void']);

        // รวมจากฐานข้อมูล: ใบเตือนวาจา/ยกเลิกไม่นับ, ใบลาที่ HR ติ๊ก "ไม่นับ" ไม่นับ
        $this->artisan('hr:apply-company-rules')->assertSuccessful();
        WarningLetter::create(['employee_id' => $this->staff->id, 'year' => 2026, 'category' => 'late', 'sequence' => 2, 'status' => 'issued']);
        WarningLetter::create(['employee_id' => $this->staff->id, 'year' => 2026, 'category' => 'absence', 'subject' => 'ขาดงาน', 'status' => 'issued']);
        WarningLetter::create(['employee_id' => $this->staff->id, 'year' => 2026, 'category' => 'absence', 'subject' => 'ขาดงาน', 'status' => 'cancelled']);
        WarningLetter::create(['employee_id' => $this->staff->id, 'year' => 2026, 'category' => 'other', 'subject' => 'ตักเตือน', 'kind' => 'verbal', 'status' => 'issued']);
        foreach ([['03', '2026-03-02', 17, false], ['03', '2026-06-01', 9, true], ['06', '2026-07-01', 3, false]] as [$code, $start, $days, $exclude]) {
            LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $this->type($code)->id, 'start_date' => $start, 'end_date' => $start,
                'day_part' => 'full', 'days' => $days, 'exclude_from_bonus' => $exclude])->forceFill(['status' => 'approved'])->save();
        }

        $row = $bonus->rows($this->user(null, 'hr'), 2026)->firstWhere('employee_code', 'S1');
        $this->assertSame([0.1, 15.0, 17.0, 0.1, 0.2, false], [$row['late_months'], $row['percent'], $row['leave_days'], $row['leave_months'], $row['months'], $row['void']]);
    }

    public function test_apply_command_sets_leave_types_shift_and_periods_idempotently(): void
    {
        Shift::query()->delete();
        $calendar = PayPeriod::create(['year' => 2026, 'month' => 10, 'start_date' => '2026-10-01', 'end_date' => '2026-10-31']);
        Position::create(['name' => 'วิศวกรสนาม'])->employees()->save($this->staff);
        $helper = Employee::create(['employee_code' => 'H1', 'first_name' => 'ธุรการ', 'position_id' => Position::create(['name' => 'ธุรการ'])->id]);

        $this->artisan('hr:apply-company-rules --dry-run --ot-groups')->assertSuccessful();
        $this->assertSame(0, Shift::count());
        $this->assertNull($this->type('11')->shares_quota_with_id);
        $this->assertSame('general', $this->staff->fresh()->ot_cap_group);

        $this->artisan('hr:apply-company-rules --ot-groups')->assertSuccessful();

        $shift = Shift::sole();
        $this->assertSame(['08:00', '17:00', true, 0], [substr($shift->start_time, 0, 5), substr($shift->end_time, 0, 5), $shift->is_default, $shift->late_grace_minutes]);
        $this->assertSame(['2026-09-26', '2026-10-25'], [$calendar->fresh()->start_date->toDateString(), $calendar->fresh()->end_date->toDateString()]);
        $this->assertSame(['senior', 'general'], [$this->staff->fresh()->ot_cap_group, $helper->fresh()->ot_cap_group]);

        // ลาป่วยมี/ไม่มีใบรับรองแพทย์ ใช้โควตาร่วม 30 วัน; ไม่มีใบรับรองลาติดกันได้ 1 วัน
        $sick = $this->type('11');
        $this->assertSame([$this->type('03')->id, 1, false], [$sick->shares_quota_with_id, $sick->max_consecutive_days, $sick->paid_during_probation]);
        $this->assertSame([2, true], [$this->type('01')->max_consecutive_days, $this->type('01')->block_adjacent_holiday]);
        $this->assertSame(3, $this->type('06')->max_consecutive_days);
        $this->assertSame($this->type('01')->id, $this->type('02')->use_after_type_id);

        // ลาคลอดตามกฎหมายปัจจุบัน 120 วัน (จ่าย 60) นับตามปฏิทิน
        $maternity = $this->type('20');
        $this->assertSame([120.0, 60, true], [$maternity->entitlementFor($this->staff, CarbonImmutable::today()), $maternity->paid_days_limit, $maternity->count_calendar_days]);
        $this->assertSame(120.0, app(LeaveService::class)->countDays($this->staff, CarbonImmutable::parse('2027-01-04'), CarbonImmutable::parse('2027-05-03'), 'full', $maternity));
        $this->assertNull($this->type('21')->entitlementFor($this->staff, CarbonImmutable::today()));   // ทำหมัน: ตามแพทย์กำหนด
        $this->assertFalse($this->type('22')->is_active);                                                 // ฝึกอบรม: รอ HR ยืนยัน

        // รันซ้ำ = ไม่มีอะไรเปลี่ยน และไม่ทับค่าที่ HR แก้เอง
        $maternity->update(['paid_days_limit' => 45]);
        Artisan::call('hr:apply-company-rules --ot-groups');
        $this->assertStringContainsString('เปลี่ยนแล้ว 0 รายการ', Artisan::output());
        $this->assertSame(45, $maternity->fresh()->paid_days_limit);
    }

    public function test_leave_rules_from_the_rulebook_are_enforced(): void
    {
        $this->artisan('hr:apply-company-rules')->assertSuccessful();
        $service = app(LeaveService::class);
        $check = fn (string $code, string $start, string $end, ?Employee $employee = null) => implode(' ', $service->validate(
            $employee ?? $this->staff, $this->type($code), CarbonImmutable::parse($start), CarbonImmutable::parse($end), 'full'));

        // ลากิจไม่เกินครั้งละ 2 วัน · พักร้อนไม่เกินครั้งละ 3 วัน
        $this->assertStringContainsString('ไม่เกิน 2 วัน', $check('01', '2026-12-14', '2026-12-16'));
        $this->assertSame('', $check('01', '2026-12-14', '2026-12-15'));
        $this->assertStringContainsString('ไม่เกิน 3 วัน', $check('06', '2026-12-14', '2026-12-17'));

        // ห้ามลาติดวันหยุดบริษัท — รวมกรณีคั่นด้วยวันหยุดประจำสัปดาห์ (ลาเสาร์ 19 → อาทิตย์หยุด → จันทร์ 21 วันหยุดบริษัท)
        Holiday::create(['date' => '2026-12-21', 'name' => 'หยุดพิเศษ']);
        $this->assertStringContainsString('ติดกับวันหยุดบริษัท', $check('01', '2026-12-19', '2026-12-19'));
        $this->assertStringContainsString('ติดกับวันหยุดบริษัท', $check('06', '2026-12-22', '2026-12-22'));
        $this->assertSame('', $check('01', '2026-12-17', '2026-12-17'));
        // HR คีย์แทนได้
        $this->assertSame([], $service->validate($this->staff, $this->type('01'), CarbonImmutable::parse('2026-12-19'), CarbonImmutable::parse('2026-12-19'), 'full', true));

        // ลาไม่รับค่าจ้างใช้ได้เมื่อสิทธิ์ลากิจรับเงินและลาพักร้อนหมดแล้ว (hr.use_after_codes)
        $this->assertStringContainsString('ให้หมดก่อน', $check('02', '2026-12-14', '2026-12-14'));
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $this->type('01')->id, 'start_date' => '2026-02-02', 'end_date' => '2026-02-02', 'day_part' => 'full', 'days' => 7])
            ->forceFill(['status' => 'approved'])->save();
        $this->assertStringContainsString('ลาพักร้อน ให้หมดก่อน', $check('02', '2026-12-14', '2026-12-14'));
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $this->type('06')->id, 'start_date' => '2026-03-02', 'end_date' => '2026-03-02', 'day_part' => 'full', 'days' => 8])
            ->forceFill(['status' => 'approved'])->save();
        $this->assertSame('', $check('02', '2026-12-14', '2026-12-14'));

        // ลาป่วยไม่มีใบรับรองแพทย์กินโควตาเดียวกับมีใบรับรอง (รวม 30 วัน)
        LeaveRequest::create(['employee_id' => $this->staff->id, 'leave_type_id' => $this->type('03')->id, 'start_date' => '2026-03-02', 'end_date' => '2026-03-02', 'day_part' => 'full', 'days' => 30])
            ->forceFill(['status' => 'approved'])->save();
        $this->assertStringContainsString('โควตาไม่พอ', implode(' ', $service->validate($this->staff, $this->type('11'), CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2026-11-30'), 'full')));

        // ทดลองงาน (119 วัน): ลาป่วยมีใบรับรองได้ค่าจ้าง ประเภทอื่นถูกหัก
        $newbie = Employee::create(['employee_code' => 'N1', 'scan_pin' => '9', 'first_name' => 'ใหม่', 'start_date' => '2026-11-02']);
        $this->assertTrue($newbie->isOnProbation(CarbonImmutable::parse('2026-11-20')));
        $this->assertFalse($newbie->isOnProbation(CarbonImmutable::parse('2027-03-01')));
        foreach ([['2026-11-10', '03'], ['2026-11-11', '11']] as [$date, $code]) {
            AttendanceDay::create(['employee_id' => $newbie->id, 'work_date' => $date, 'day_type' => 'workday', 'status' => 'leave', 'leave_days' => 1, 'leave_type_id' => $this->type($code)->id]);
        }
        $row = app(AttendanceSummary::class)->rows($this->user(null, 'hr'), CarbonImmutable::parse('2026-10-26'), CarbonImmutable::parse('2026-11-25'))->firstWhere('employee_code', 'N1');
        $this->assertSame([1.0, 1.0], [$row['leave_paid_days'], $row['leave_unpaid_days']]);
    }

    public function test_rule_pages_are_restricted_and_settings_can_be_edited(): void
    {
        $this->late('2026-03-05', 130);
        $this->staff->salaries()->create(['effective_date' => '2026-01-01', 'base_salary' => 23456]);

        $this->actingAs($this->user(null, 'hr'));
        foreach (['rules/company-rules', 'discipline-report', 'warning-letters', 'warning-letters/create', 'rules/leave-types/'.$this->type('01')->id.'/edit', 'employees/'.$this->staff->id.'/edit'] as $page) {
            $this->get("/admin/{$page}")->assertOk();
        }
        $this->get('/admin/payroll-time-report')->assertForbidden();             // ตัวเลขเงิน: เฉพาะบัญชี
        Livewire::test(DisciplineReport::class)->assertOk()->assertSee('S1')->assertSee('ใบเตือน 1');
        Livewire::test(ListWarningLetters::class)->callAction('syncWarnings', data: ['year' => 2026]);   // ปุ่มอยู่โซนแก้ไข ไม่อยู่หน้าดูข้อมูล
        $this->assertSame(1, WarningLetter::where('status', 'pending')->count());

        // HR แก้เกณฑ์ → มีผลกับการคำนวณทันที และงวดที่เปิดอยู่ขยับตามวันตัดยอด
        $period = PayPeriod::forMonth(2026, 11);
        Livewire::test(CompanyRules::class)->assertOk()
            ->set('data.late_grace_minutes', 60)->set('data.cutoff_day', 0)->call('save')->assertHasNoErrors();
        $this->assertSame(60, HrRules::value('late_grace_minutes'));
        $this->assertSame(70, app(LateService::class)->excess(130));
        $this->assertSame(['2026-11-01', '2026-11-30'], [$period->fresh()->start_date->toDateString(), $period->fresh()->end_date->toDateString()]);

        $this->actingAs($this->user(null, 'payroll'));
        $this->get('/admin/payroll-time-report?month=2026-03')->assertOk()->assertSee('S1');
        $this->get('/admin/rules/company-rules')->assertOk();                          // ดูได้ แก้ไม่ได้
        Livewire::test(CompanyRules::class)->call('save')->assertForbidden();

        $this->actingAs($this->user($this->staff, 'employee'));
        foreach (['rules/company-rules', 'discipline-report', 'warning-letters', 'payroll-time-report'] as $page) {
            $this->get("/admin/{$page}")->assertForbidden();
        }
    }
}
