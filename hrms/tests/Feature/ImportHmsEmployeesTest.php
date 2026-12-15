<?php

namespace Tests\Feature;

use App\Console\Commands\ImportHmsEmployees;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportHmsEmployeesTest extends TestCase
{
    use RefreshDatabase;

    private function writeJson(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'hms');
        file_put_contents($path, json_encode($rows, JSON_UNESCAPED_UNICODE));

        return $path;
    }

    private function rows(int $count = 20): array
    {
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $rows[] = [
                'hms_emp_id' => (string) (1000 + $i),
                'full_name' => "นายทดสอบ{$i} นามสกุล{$i}",
                'nickname' => "เล่น{$i}",
                'dept' => $i % 2 ? 'D007: ฝ่ายทรัพยากรบุคคล' : 'D012: ฝ่ายก่อสร้างโครงการ Alpha',
                'emp_type' => $i === 1 ? 'พนักงานเหมาจ่าย' : 'พนักงานรายเดือน',
                'active' => true,
            ];
        }

        return $rows;
    }

    public function test_split_name(): void
    {
        $this->assertSame(['นางสาว', 'สมหญิง', 'ใจดี'], ImportHmsEmployees::splitName('นางสาวสมหญิง  ใจดี'));
        $this->assertSame(['นาย', 'สมชาย', 'ณ อยุธยา'], ImportHmsEmployees::splitName('นายสมชาย ณ อยุธยา'));
        $this->assertSame([null, 'John', 'Smith'], ImportHmsEmployees::splitName('John Smith'));
    }

    public function test_import_creates_employees_and_departments(): void
    {
        $this->artisan('hr:import-hms', ['file' => $this->writeJson($this->rows())])->assertSuccessful();

        $this->assertSame(20, Employee::count());
        $this->assertSame(2, Department::count());
        $first = Employee::where('employee_code', '1001')->first();
        $this->assertSame('lumpsum', $first->employment_type);
        $this->assertSame('ทดสอบ1', $first->first_name);
        $this->assertSame('1001', $first->scan_pin);
        $this->assertSame('D007', $first->department->code);
        $this->assertSame('office', $first->department->type);
        $this->assertSame('HO', $first->site->code);

        // ฝ่ายก่อสร้างโครงการ → ได้ไซต์งานคู่กัน และพนักงานถูกตั้งไซต์ตามหน่วยงาน
        $siteStaff = Employee::where('employee_code', '1002')->first();
        $this->assertSame('project', $siteStaff->department->type);
        $this->assertSame('Alpha', $siteStaff->site->name);
    }

    public function test_reimport_keeps_hr_edits_and_marks_resigned(): void
    {
        $rows = $this->rows();
        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows)]);
        Employee::where('employee_code', '1002')->update(['phone' => '0812345678', 'status' => 'probation']);

        $rows[2]['active'] = false; // 1003 ลาออก
        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows)])->assertSuccessful();

        $this->assertSame(20, Employee::count());
        $this->assertSame('0812345678', Employee::where('employee_code', '1002')->value('phone'));
        $this->assertSame('probation', Employee::where('employee_code', '1002')->value('status'));
        $this->assertSame('resigned', Employee::where('employee_code', '1003')->value('status'));
    }

    public function test_registry_fields_fill_blanks_and_never_overwrite_silently(): void
    {
        $rows = $this->rows();
        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows)]);
        Employee::where('employee_code', '1002')->update(['start_date' => '2020-01-15']);

        // รายงานทะเบียนพนักงาน LegacyHR: มีตำแหน่ง + วันเริ่มงาน (รับได้ทั้ง ค.ศ. และ dd/mm/พ.ศ.)
        $rows[0] += ['position' => 'วิศวกรสนาม', 'start_date' => '01/06/2563', 'gender' => 'ชาย'];
        $rows[1] += ['position' => 'โฟร์แมน', 'start_date' => '2021-03-01'];

        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows), '--dry-run' => true])->assertSuccessful();
        $this->assertNull(Employee::where('employee_code', '1001')->value('position_id'));

        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows)])->assertSuccessful();
        $first = Employee::where('employee_code', '1001')->first();
        $this->assertSame(['วิศวกรสนาม', '2020-06-01', 'male'], [$first->position->name, $first->start_date->toDateString(), $first->gender]);
        // 1002: ตำแหน่งว่าง → เติม; วันเริ่มงานที่ HR แก้ไว้ไม่ถูกทับ จนกว่าจะสั่ง --overwrite
        $second = Employee::where('employee_code', '1002')->first();
        $this->assertSame(['โฟร์แมน', '2020-01-15'], [$second->position->name, $second->start_date->toDateString()]);

        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows), '--overwrite' => true])->assertSuccessful();
        $this->assertSame('2021-03-01', Employee::where('employee_code', '1002')->first()->start_date->toDateString());
    }

    public function test_personal_fields_fill_blanks_without_printing_values_and_blank_type_is_kept(): void
    {
        $rows = $this->rows();
        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows)]);
        Employee::where('employee_code', '1002')->first()->update(['national_id' => '1111111111111']);

        // ทะเบียนพนักงานของ HR: วันเกิด เบอร์โทร เลขบัตร (มีช่องว่างนำหน้า) · 1001 เหมาจ่ายแต่ช่องประเภทว่าง
        unset($rows[0]['emp_type']);
        $rows[0] += ['birth_date' => '07/09/1981', 'phone' => '0812345678', 'national_id' => ' 1234567890123'];
        $rows[1] += ['national_id' => '2222222222222'];

        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows)])
            ->expectsOutputToContain('1002: national_id ไม่ตรงกับในระบบ')
            ->doesntExpectOutputToContain('2222222222222')
            ->assertSuccessful();

        $first = Employee::where('employee_code', '1001')->first();
        $this->assertSame(['1981-09-07', '0812345678', '1234567890123', 'lumpsum'], [$first->birth_date->toDateString(), $first->phone, $first->national_id, $first->employment_type]);
        $this->assertNotSame('1234567890123', $first->getRawOriginal('national_id')); // เก็บแบบเข้ารหัส
        $this->assertSame('1111111111111', Employee::where('employee_code', '1002')->first()->national_id);
    }

    public function test_site_follows_department_move_and_new_hires_start_on_probation(): void
    {
        $rows = $this->rows();
        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows)]);
        $manual = Employee::where('employee_code', '1004')->first();                  // HR ตั้งไซต์เอง (ต่างจากหน่วยงาน)
        $manual->update(['site_id' => Employee::where('employee_code', '1001')->value('site_id')]);

        // 1002, 1004 ย้ายจาก Alpha ไปโครงการใหม่ · 1021 เข้าใหม่เมื่อ 10 วันก่อน · 1022 นักศึกษาฝึกงาน
        $rows[1]['dept'] = $rows[3]['dept'] = 'D019: ฝ่ายก่อสร้างโครงการ Charlie';
        $rows[] = ['hms_emp_id' => '1021', 'full_name' => 'นายเข้า ใหม่', 'dept' => 'D019: ฝ่ายก่อสร้างโครงการ Charlie', 'emp_type' => 'พนักงานรายเดือน', 'active' => true,
            'start_date' => now()->subDays(10)->toDateString()];
        $rows[] = ['hms_emp_id' => '1022', 'full_name' => 'นางสาวฝึก งาน', 'dept' => 'D019: ฝ่ายก่อสร้างโครงการ Charlie', 'emp_type' => 'พาร์ตไทม์', 'active' => true,
            'start_date' => '2020-01-01', 'probation_end_date' => '2020-04-29'];
        $this->artisan('hr:import-hms', ['file' => $this->writeJson($rows)])->assertSuccessful();

        $moved = Employee::where('employee_code', '1002')->first();
        $this->assertSame(['D019', 'Charlie'], [$moved->department->code, $moved->site->name]);
        $this->assertSame(['D019', 'HO'], [$manual->fresh()->department->code, $manual->fresh()->site->code]);
        $this->assertSame('probation', Employee::where('employee_code', '1021')->value('status'));
        $this->assertSame(['parttime', 'active'], [Employee::where('employee_code', '1022')->value('employment_type'), Employee::where('employee_code', '1022')->value('status')]);
    }

    public function test_small_payload_is_refused(): void
    {
        $this->artisan('hr:import-hms', ['file' => $this->writeJson($this->rows(5))])->assertFailed();
        $this->assertSame(0, Employee::count());
    }
}
