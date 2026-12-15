<?php

namespace Tests\Feature;

use App\Models\AttendanceCycleSummary;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveOpeningBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Services\AttendanceProcessor;
use App\Services\LateService;
use App\Services\LeaveService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\Holidays2026Seeder;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/** นำเข้าประวัติย้อนหลังจาก LegacyHR: การสแกน (รายงานการลงเวลา) + การลา (รายงานรายละเอียดโควตาการลา) */
class LegacyhrHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 10:00:00');
        config(['hr.rules.lunch_scan_required' => false]); // fixture สแกนแค่เข้า/ออก — กฎสแกนพักทดสอบใน AttendanceProcessorTest
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        $this->seed(LeaveTypeSeeder::class);
        Shift::create(['code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $this->staff = Employee::create(['employee_code' => '65005', 'scan_pin' => '65005', 'first_name' => 'ธนา', 'start_date' => '2022-11-22']);
    }

    /** @param  array<int, array<int, mixed>>  $rows */
    private function xlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hs').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return $path;
    }

    public function test_scan_report_is_imported_once_and_feeds_attendance(): void
    {
        $file = $this->xlsx([
            ['ข้อมูลการลงเวลาทำงานตั้งแต่วันที่ 01/01/2026 ถึง 31/03/2026'],
            ['ลำดับ', 'รหัสพนักงาน', 'รหัสลายนิ้วมือ', 'ชื่อ-นามสกุล', 'ตำแหน่ง', 'วิธีการ', 'ลงเวลา', 'ชื่อสถานที่', 'สถานที่', 'ชื่ออุปกรณ์', 'รายละเอียดการลงเวลา'],
            ['สำนักงานสาขา: บริษัท (สำนักงานใหญ่)'],
            ['แผนก: ฝ่าย IT'],
            [1, '65005', '65005', 'ธนา (เอิน)', 'IT Support', 'Fingerprint', '05/01/2026 08:20:00', '', '', 'office', ''],
            [2, '65005', '65005', 'ธนา (เอิน)', 'IT Support', 'Fingerprint', '05/01/2026 17:05:00', '', '', 'office', ''],
            [3, '65005', '65005', 'ธนา (เอิน)', 'IT Support', 'Facial', '06/01/2569 07:55:10', '7.89,98.39', '', '', ''],
            [4, '99999', '99999', 'ไม่อยู่ในระบบ', '', 'Fingerprint', '06/01/2026 08:00:00', '', '', 'store', ''],
        ]);

        Artisan::call('hr:import-hs-scans', ['file' => $file, '--dry-run' => true]);
        $this->assertSame(0, AttendancePunch::count());
        $this->assertStringContainsString('อ่าน 4 รายการ', Artisan::output());

        Artisan::call('hr:import-hs-scans', ['file' => $file]);
        $output = Artisan::output();
        $this->assertStringContainsString('บันทึกใหม่ 4', $output);
        $this->assertStringContainsString('99999', $output);                       // รหัสที่ไม่ตรงกับพนักงานถูกรายงาน
        $this->assertSame(4, AttendancePunch::where('source', 'legacyhr')->count());

        $face = AttendancePunch::where('pin', '65005')->orderByDesc('punched_at')->first();
        $this->assertSame(['2026-01-06 07:55:10', 'HS-unknown', 7.89], [$face->punched_at->format('Y-m-d H:i:s'), $face->device_sn, $face->latitude]);   // ปี พ.ศ. ถูกแปลง + พิกัด

        Artisan::call('hr:import-hs-scans', ['file' => $file]);                    // นำเข้าซ้ำไม่เพิ่มแถว
        $this->assertSame(4, AttendancePunch::count());

        $day = app(AttendanceProcessor::class)->processDay($this->staff, CarbonImmutable::parse('2026-01-05'));
        $this->assertSame(['late', 20], [$day->status, $day->late_minutes]);
    }

    public function test_leave_detail_report_becomes_approved_leave_history(): void
    {
        LeaveOpeningBalance::create(['employee_id' => $this->staff->id, 'leave_type_id' => LeaveType::where('code', '06')->value('id'), 'year' => 2026, 'entitlement' => 6, 'used' => 3]);
        $file = $this->xlsx([
            ['รายงานรายละเอียดโควตาการลา'],
            ['ลำดับ', 'วันที่', 'ปี', 'ประเภทการลา', 'ช่องทาง', 'ชั่วโมงการลา', 'หมายเหตุ'],
            ['65005: ธนา ทดสอบ (เอิน) แผนก: ฝ่าย IT'],
            [1, '05/01/2026', 2026, 'ลากิจฉุกเฉิน (ใช้โควต้าร่วมกับลากิจได้รับค่าจ้าง)', 'Calculation', '0.1250', 'ไปธนาคาร'],
            [2, '24/01/2026', 2026, 'ขาดงาน', 'Calculation', '0.5000', 'Auto Lost Detection'],
            [3, '26/01/2026', 2026, 'ลาพักร้อน', 'Calculation', '1.0000', 'ไป ตปท.'],
            [4, '27/01/2026', 2026, 'ลาพักร้อน', 'Calculation', '1.0000', 'ไป ตปท.'],
            [5, '28/01/2026', 2026, 'ลาพักร้อน', 'Calculation', '1.0000', 'ไป ตปท.'],
            [6, '10/02/2026', 2026, 'ลาป่วยไม่มีใบรับรองแพทย์', 'Manual', '0.5000', ''],
            [7, '02/01/2025', 2025, 'ลาพักร้อน', 'Calculation', '1.0000', 'ปีก่อน'],
            ['77777: ไม่อยู่ ในระบบ แผนก: -'],
            [1, '05/01/2026', 2026, 'ลาพักร้อน', 'Calculation', '1.0000', ''],
        ]);

        Artisan::call('hr:import-hs-leaves', ['files' => [$file], '--year' => 2026, '--dry-run' => true]);
        $this->assertSame(0, LeaveRequest::count());

        Artisan::call('hr:import-hs-leaves', ['files' => [$file], '--year' => 2026]);
        $output = Artisan::output();
        $this->assertStringContainsString('77777', $output);
        $this->assertStringContainsString('ขาดงานใน LegacyHR 0.5 วัน', $output);

        // 3 ใบ: ลากิจฉุกเฉิน 1 ชม. · พักร้อน 26–28 ม.ค. รวมเป็นใบเดียว 3 วัน · ลาป่วยครึ่งวัน — ทุกใบอนุมัติแล้ว
        $requests = LeaveRequest::orderBy('start_date')->get();
        $this->assertSame(['hour', 'full', 'am'], $requests->pluck('day_part')->all());
        $this->assertSame([0.125, 3.0, 0.5], $requests->pluck('days')->all());
        $this->assertSame(['2026-01-26', '2026-01-28', 'approved', 'legacyhr'], [$requests[1]->start_date->toDateString(), $requests[1]->end_date->toDateString(), $requests[1]->status, $requests[1]->source]);

        // ยอดใช้ไปที่ยกมาไม่ถูกนับซ้ำ: สิทธิ์ 6 ใช้ 3 (จากประวัติ) เหลือ 3
        $balance = app(LeaveService::class)->balance($this->staff, LeaveType::where('code', '06')->first(), 2026);
        $this->assertSame([6.0, 3.0, 3.0], [$balance['entitlement'], $balance['used'], $balance['remaining']]);

        Artisan::call('hr:import-hs-leaves', ['files' => [$file], '--year' => 2026]);   // นำเข้าซ้ำ = แทนที่ชุดเดิม
        $this->assertSame(3, LeaveRequest::count());

        // ลา 1 ชม. หักล้างสาย 60 นาที: เข้า 09:10 (สาย 70) เหลือสาย 10 · ลาพักร้อนเต็มวัน = สถานะลา
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '65005', 'punched_at' => '2026-01-05 09:10:00']);
        AttendancePunch::create(['device_sn' => 'T', 'pin' => '65005', 'punched_at' => '2026-01-05 17:00:00']);
        $processor = app(AttendanceProcessor::class);
        $day = $processor->processDay($this->staff, CarbonImmutable::parse('2026-01-05'));
        $this->assertSame(['late', 10, 0.125], [$day->status, $day->late_minutes, $day->leave_days]);
        $this->assertSame('leave', $processor->processDay($this->staff, CarbonImmutable::parse('2026-01-27'))->status);
        $this->assertSame(0.125, AttendanceDay::whereDate('work_date', '2026-01-05')->first()->leave_days);
    }

    public function test_shift_import_assigns_per_employee_shifts_and_no_scan_shift_is_never_absent(): void
    {
        Shift::query()->delete();
        Shift::create(['code' => 'NORMAL', 'name' => 'กะปกติ', 'start_time' => '08:00', 'end_time' => '17:00', 'break_start' => '12:00', 'break_end' => '13:00',
            'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $sales = Employee::create(['employee_code' => '68018', 'scan_pin' => '68018', 'first_name' => 'เซลส์']);
        $driver = Employee::create(['employee_code' => '58003', 'scan_pin' => '58003', 'first_name' => 'คนขับ']);

        $file = tempnam(sys_get_temp_dir(), 'shift');
        file_put_contents($file, json_encode(['default' => 'WC001', 'shifts' => [
            ['code' => 'WC001', 'name' => 'WC001 08:00–17:00', 'start' => '08:00', 'end' => '17:00', 'break_start' => '12:00', 'break_end' => '13:00'],
            ['code' => 'WC002', 'name' => 'WC002 09:00–18:00', 'start' => '09:00', 'end' => '18:00', 'break_start' => '12:00', 'break_end' => '13:00'],
            ['code' => 'WC003', 'name' => 'WC003 ไม่ต้องลงเวลา', 'start' => '08:00', 'end' => '17:00', 'requires_scan' => false],
        ], 'assignments' => ['WC002' => ['68018'], 'WC003' => ['58003', '00000']]]));

        Artisan::call('hr:import-shifts', ['file' => $file, '--dry-run' => true]);
        $this->assertSame(['NORMAL'], Shift::pluck('code')->all());

        Artisan::call('hr:import-shifts', ['file' => $file]);
        $this->assertStringContainsString('00000', Artisan::output());
        $this->assertSame(['WC001', 'WC002', 'WC003'], Shift::orderBy('code')->pluck('code')->all());       // NORMAL ถูกเปลี่ยนรหัส ไม่สร้างซ้ำ
        $this->assertTrue(Shift::where('code', 'WC001')->value('is_default'));
        $this->assertSame(['WC002', 'WC003', null], [$sales->fresh()->shift->code, $driver->fresh()->shift->code, $this->staff->fresh()->shift_id]);

        Artisan::call('hr:import-shifts', ['file' => $file]);
        $this->assertStringContainsString('เปลี่ยนแล้ว 0 รายการ', Artisan::output());

        // กะ 09:00: เข้า 08:50 ไม่สาย (กะ 08:00 จะสาย 50 นาที) · กะ "ไม่ต้องลงเวลา" ของ LegacyHR ไม่มีผลแล้ว: คนขับรถไม่สแกน = ขาด
        $processor = app(AttendanceProcessor::class);
        foreach (['08:50:00', '18:05:00'] as $time) {
            AttendancePunch::create(['device_sn' => 'T', 'pin' => '68018', 'punched_at' => "2026-01-05 {$time}"]);
        }
        $day = $processor->processDay($sales->fresh(), CarbonImmutable::parse('2026-01-05'));
        $this->assertSame(['present', 0], [$day->status, $day->late_minutes]);
        $day = $processor->processDay($driver->fresh(), CarbonImmutable::parse('2026-01-05'));
        $this->assertSame(['absent', 1.0, 0], [$day->status, $day->absent_days, $day->late_minutes]);

        // ไม่ต้องสแกนกำหนดที่หน่วยงาน (ฝ่ายบริหารฝ่ายเดียว): ไม่สแกนเลยก็นับว่ามาปกติ ไม่สาย ไม่ขาด
        $management = Department::create(['code' => 'D001', 'name' => 'ฝ่ายบริหาร', 'requires_scan' => false]);
        $boss = Employee::create(['employee_code' => '51001', 'scan_pin' => '51001', 'first_name' => 'ผู้บริหาร', 'department_id' => $management->id]);
        $day = $processor->processDay($boss->fresh(), CarbonImmutable::parse('2026-01-05'));
        $this->assertSame(['present', 0.0, 0], [$day->status, $day->absent_days, $day->late_minutes]);
        $driver->update(['department_id' => $management->id]);
        $this->assertSame('present', $processor->processDay($driver->fresh(), CarbonImmutable::parse('2026-01-05'))->status);
    }

    public function test_time_summary_from_legacyhr_overrides_computed_lateness_for_that_cycle(): void
    {
        $rows = [
            ['รายงานสรุปผลเวลาการทำงาน'],
            ['ลำดับ', 'ชื่อ-นามสกุล', 'วันทำงาน', 'มาทำงาน', '', 'สาย', '', 'พักเกิน', '', 'ขาดงาน', '', 'วันทำงานพิเศษ'],
            ['', '', 'วัน', 'วัน', 'ชั่วโมง', 'วัน', 'นาที', 'วัน', 'นาที', 'วัน', 'ชั่วโมง', 'วัน'],
            ['สำนักงานสาขา B00001 บริษัท'],
            ['แผนก D008 ฝ่าย IT'],
            ['65005', 'ธนา ทดสอบ (เอิน)', 26, 25, '200:00:00', 4, '95', '', '', 0.5, '04:00', ''],
        ];
        for ($i = 1; $i <= 20; $i++) {
            $rows[] = [(string) (70000 + $i), "คนที่ {$i}", 26, 26, '208:00:00', '', '', '', '', '', '', ''];
        }
        $file = $this->xlsx($rows);

        // ระบบคำนวณเองได้ 500 นาทีในรอบ มี.ค. (กะ/วันหยุดไม่ตรงจริง) — ยอดจาก LegacyHR 95 นาทีต้องถูกใช้แทน
        AttendanceDay::create(['employee_id' => $this->staff->id, 'work_date' => '2026-03-10', 'day_type' => 'workday', 'status' => 'late', 'late_minutes' => 500, 'punch_count' => 2]);
        AttendanceDay::create(['employee_id' => $this->staff->id, 'work_date' => '2026-04-10', 'day_type' => 'workday', 'status' => 'late', 'late_minutes' => 40, 'punch_count' => 2]);
        $late = app(LateService::class);
        $this->assertSame(500, $late->cycleLate($this->staff, 2026, 3));

        Artisan::call('hr:import-hs-timecalc', ['file' => $file, '--year' => 2026, '--month' => 3, '--dry-run' => true]);
        $this->assertDatabaseCount('attendance_cycle_summaries', 0);

        Artisan::call('hr:import-hs-timecalc', ['file' => $file, '--year' => 2026, '--month' => 3]);
        $output = Artisan::output();
        $this->assertStringContainsString('21 คน · สาย 1 คน รวม 95 นาที · เกินอนุโลม 1 คน รวม 65 นาที · ขาดงาน 0.5 วัน', $output);
        $this->assertStringContainsString('70001', $output);                       // ไม่พบในระบบ → รายงาน ไม่สร้างแถว
        $summary = AttendanceCycleSummary::sole();
        $this->assertSame([26.0, 25.0, 4, 95, 0.5, '2026-02-26', '2026-03-25'], [$summary->work_days, $summary->present_days, $summary->late_count,
            $summary->late_minutes, $summary->absent_days, $summary->from_date->toDateString(), $summary->to_date->toDateString()]);

        Artisan::call('hr:import-hs-timecalc', ['file' => $file, '--year' => 2026, '--month' => 3]);   // รันซ้ำไม่เพิ่มแถว
        $this->assertDatabaseCount('attendance_cycle_summaries', 1);

        // รอบ มี.ค. ใช้ 95 (เกินอนุโลม 65) · รอบ เม.ย. ไม่มียอดยกมา ยังคิดจากสรุปรายวัน 40 (เกิน 10) → สะสม 75
        $this->assertSame(95, $late->cycleLate($this->staff, 2026, 3));
        $year = $late->yearSummary($late->yearMatrix(2026)[$this->staff->id]);
        $this->assertSame([[3 => 95, 4 => 40], 75, 0], [$year['late'], $year['accumulated'], $year['level']]);
    }

    public function test_company_holidays_2026_follow_legacyhr(): void
    {
        Holiday::create(['date' => '2026-08-08', 'name' => 'HR แก้ชื่อเอง', 'type' => 'company']);
        $this->seed(Holidays2026Seeder::class);
        $this->seed(Holidays2026Seeder::class);

        $this->assertSame(18, Holiday::whereYear('date', 2026)->count());
        $this->assertSame('HR แก้ชื่อเอง', Holiday::whereDate('date', '2026-08-08')->value('name'));
        $this->assertTrue(Holiday::whereDate('date', '2026-04-17')->exists());
    }
}
