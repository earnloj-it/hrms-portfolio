<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentLineTest extends TestCase
{
    use RefreshDatabase;

    public function test_probation_ends_on_the_pass_date(): void
    {
        $make = fn (string $code, array $extra) => Employee::create($extra + ['employee_code' => $code, 'first_name' => $code, 'status' => 'probation']);
        $make('passed', ['probation_end_date' => today()]);
        $make('not-yet', ['probation_end_date' => today()->addDay()]);
        $make('by-start', ['start_date' => today()->subYear()]);
        $make('no-dates', []);

        $this->assertSame(2, Employee::confirmPassedProbation());
        $this->assertSame(['passed', 'by-start'], Employee::where('status', 'active')->pluck('employee_code')->all());
    }

    public function test_people_follow_the_department_line_and_personal_exceptions_stay(): void
    {
        $make = fn (string $code, array $extra = []) => Employee::create($extra + ['employee_code' => $code, 'first_name' => "คน{$code}"]);
        [$md, $pm, $pm2, $other] = [$make('1'), $make('2'), $make('3'), $make('4')];
        [$siteA, $siteB] = [Site::create(['code' => 'A', 'name' => 'A', 'type' => 'site']), Site::create(['code' => 'B', 'name' => 'B', 'type' => 'site'])];
        $dept = Department::create(['code' => 'DA', 'name' => 'โครงการ A', 'type' => 'project', 'site_id' => $siteA->id, 'head_employee_id' => $pm->id, 'director_employee_id' => $md->id]);
        $deptB = Department::create(['code' => 'DB', 'name' => 'โครงการ B', 'type' => 'project', 'site_id' => $siteB->id, 'head_employee_id' => $pm2->id, 'director_employee_id' => $md->id]);

        // คนใหม่ได้สายและไซต์ของหน่วยงาน · หัวหน้าหน่วยงานขึ้นตรงกรรมการ · ตั้งต่างไว้ = ข้อยกเว้น
        $pm->update(['department_id' => $dept->id]);
        $worker = $make('5', ['department_id' => $dept->id]);
        $odd = $make('6', ['department_id' => $dept->id, 'manager_id' => $other->id, 'site_id' => $siteB->id]);
        $line = fn (Employee $e) => [$e->refresh()->manager_id, $e->director_id, $e->site_id];
        $this->assertSame([$md->id, $md->id, $siteA->id], $line($pm));
        $this->assertSame([$pm->id, $md->id, $siteA->id], $line($worker));
        $this->assertSame([$other->id, $md->id, $siteB->id], $line($odd));
        $this->assertSame([false, true], [$worker->hasOwnLine(), $odd->hasOwnLine()]);
        $this->assertTrue($siteA->pm->is($pm));

        // เปลี่ยน PM ที่หน่วยงาน: คนที่ตามหน่วยงานเปลี่ยนตาม ข้อยกเว้นคงเดิม
        $dept->update(['head_employee_id' => $pm2->id]);
        $this->assertSame($pm2->id, $line($worker)[0]);
        $this->assertSame($other->id, $line($odd)[0]);

        // ย้ายหน่วยงาน: สายและไซต์ตามหน่วยงานใหม่ · ล้างข้อยกเว้น = กลับไปตามหน่วยงาน
        $deptB->update(['head_employee_id' => $pm->id]);
        $worker->update(['department_id' => $deptB->id]);
        $this->assertSame([$pm->id, $md->id, $siteB->id], $line($worker));
        $odd->update(['manager_id' => null]);
        $this->assertSame($pm2->id, $line($odd)[0]);
    }
}
