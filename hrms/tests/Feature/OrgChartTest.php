<?php

namespace Tests\Feature;

use App\Filament\Pages\OrgChart;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class OrgChartTest extends TestCase
{
    use RefreshDatabase;

    public function test_tree_groups_people_under_directing_board_member_by_department(): void
    {
        $board = Department::create(['code' => 'D001', 'name' => 'ฝ่ายบริหาร', 'requires_scan' => false]);
        $site = Department::create(['code' => 'D010', 'name' => 'โครงการ A']);
        $acc = Department::create(['code' => 'D002', 'name' => 'ฝ่ายบัญชี']);
        $make = fn (string $code, Department $d, array $more = []) => Employee::create(['employee_code' => $code, 'first_name' => 'คน'.$code, 'department_id' => $d->id, 'start_date' => '2024-01-01'] + $more);

        $md1 = $make('51001', $board);
        $md2 = $make('51002', $board);
        $make('68015', $board);   // ผู้บริหารที่ไม่ได้กำกับสายงาน — ไม่อยู่ในผังและไม่นับเป็น "ยังไม่ได้กำหนด"
        $pm = $make('67004', $site, ['manager_id' => $md2->id, 'director_id' => $md2->id]);
        $make('69001', $site, ['manager_id' => $pm->id, 'director_id' => $md2->id]);
        $make('69002', $site, ['manager_id' => $pm->id, 'director_id' => $md2->id]);
        $make('66002', $acc, ['manager_id' => $md1->id]);   // ไม่มีกรรมการกำกับ แต่หัวหน้าเป็นกรรมการ → อยู่สายนั้น
        $loose = $make('69009', $acc);
        $make('60000', $site, ['manager_id' => $pm->id, 'director_id' => $md2->id, 'status' => 'resigned']);

        $tree = OrgChart::tree();

        $this->assertSame(['51001', '51002'], $tree['tops']->map(fn (array $t) => $t['employee']->employee_code)->all());
        $this->assertSame(['ฝ่ายบัญชี' => ['66002']], $tree['tops'][0]['departments']->map(fn (Collection $c) => $c->pluck('employee_code')->all())->all());
        // หัวหน้า (มีลูกทีม) ขึ้นก่อน และคนลาออกไม่อยู่ในผัง
        $this->assertSame(['67004', '69001', '69002'], $tree['tops'][1]['departments']['โครงการ A']->pluck('employee_code')->all());
        $this->assertSame(2, $tree['reports'][$pm->id]);
        $this->assertSame([$loose->id], $tree['unassigned']->pluck('id')->all());
        $this->assertSame(6, $tree['total']);
        $this->assertSame([2, 2, 1], OrgChart::chains(collect(range(1, 5)), 2)->map->count()->all());
    }

    public function test_page_and_print_open_for_hr_and_executives_only(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $d = Department::create(['code' => 'D001', 'name' => 'ฝ่ายบริหาร']);
        $md = Employee::create(['employee_code' => '51001', 'first_name' => 'ชยพล', 'department_id' => $d->id, 'start_date' => '2020-01-01']);
        Employee::create(['employee_code' => '65005', 'first_name' => 'ธนวัฒน์', 'department_id' => $d->id, 'start_date' => '2022-01-01', 'manager_id' => $md->id, 'director_id' => $md->id]);

        foreach (['hr_officer', 'executive'] as $role) {
            $this->actingAs(tap(User::factory()->create())->assignRole($role));
            $this->get('/admin/org-chart')->assertOk()->assertSee('ชยพล')->assertSee('ธนวัฒน์')->assertSee('ดาวน์โหลด PDF');
            $this->get(route('org-chart.print'))->assertOk()->assertSee('ธนวัฒน์')->assertSee('A3 แนวนอน 2 หน้า');
        }

        $this->actingAs(User::factory()->create());
        $this->get('/admin/org-chart')->assertForbidden();
        $this->get(route('org-chart.print'))->assertForbidden();
    }
}
