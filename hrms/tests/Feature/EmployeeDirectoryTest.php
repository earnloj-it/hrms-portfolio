<?php

namespace Tests\Feature;

use App\Filament\Resources\Employees\Pages\EmployeeJob;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Models\Department;
use App\Models\DepartmentMove;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Site;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** หน้าพนักงานแบบหน่วยงานซ้าย-รายชื่อขวา + ย้ายคนเข้าหน่วยงาน + ประวัติการย้าย */
class EmployeeDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private Department $office;

    private Department $oldProject;

    private Department $newProject;

    private Employee $engineer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
        CarbonImmutable::setTestNow('2026-12-03 10:00:00');
        $this->seed(RolePermissionSeeder::class);

        $oldSite = Site::create(['code' => 'S1', 'name' => 'ไซต์เก่า']);
        $newSite = Site::create(['code' => 'S2', 'name' => 'ไซต์ใหม่']);
        $this->office = Department::create(['code' => 'D003', 'name' => 'ฝ่ายต้นทุน', 'type' => 'office']);
        $this->oldProject = Department::create(['code' => 'D018', 'name' => 'ฝ่ายก่อสร้างโครงการ โรงแรมเก่า', 'type' => 'project', 'site_id' => $oldSite->id]);
        $this->newProject = Department::create(['code' => 'D020', 'name' => 'ฝ่ายก่อสร้างโครงการ คอนโดใหม่', 'type' => 'project', 'site_id' => $newSite->id]);

        $position = Position::create(['name' => 'วิศวกรสนาม']);
        Employee::create(['employee_code' => '60001', 'first_name' => 'ต้นทุน', 'last_name' => 'หนึ่ง', 'department_id' => $this->office->id]);
        $this->engineer = Employee::create(['employee_code' => '60002', 'prefix' => 'นาย', 'first_name' => 'สมชาย', 'last_name' => 'ใจดี', 'nickname' => 'ชาย', 'department_id' => $this->oldProject->id, 'site_id' => $oldSite->id, 'position_id' => $position->id, 'start_date' => '2022-05-01']);
        Employee::create(['employee_code' => '60003', 'first_name' => 'ทดลอง', 'last_name' => 'งาน', 'status' => 'probation', 'department_id' => $this->oldProject->id, 'employment_type' => 'daily']);
        Employee::create(['employee_code' => '60004', 'first_name' => 'ลาออก', 'last_name' => 'แล้ว', 'status' => 'resigned', 'department_id' => $this->oldProject->id]);
    }

    private function user(string $role, ?Employee $employee = null): User
    {
        $user = User::factory()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);

        return $user;
    }

    public function test_rail_lists_departments_with_headcount_and_picking_one_shows_its_people(): void
    {
        $this->actingAs($this->user('hr'));

        $this->get('/admin/employees')->assertOk()
            ->assertSeeInOrder(['ทุกหน่วยงาน', 'สำนักงาน / ส่วนกลาง', 'ฝ่ายต้นทุน', 'โครงการก่อสร้าง', 'โรงแรมเก่า', 'คอนโดใหม่'])
            ->assertSee('60001')->assertSee('60002')->assertSee('60003')
            ->assertDontSee('60004');                          // พ้นสภาพไม่ขึ้นในแท็บ "กำลังทำงาน"

        $page = Livewire::test(ListEmployees::class)->call('pick', (string) $this->oldProject->id);
        $page->assertSet('department', (string) $this->oldProject->id)
            ->assertSee('ฝ่ายก่อสร้างโครงการ โรงแรมเก่า')->assertSee('D018')
            ->assertSee('60002')->assertSee('60003')->assertSee('รายวัน')
            ->assertDontSee('60001')->assertDontSee('60004');
        $this->assertSame(['working' => 2, 'probation' => 1, 'resigned' => 1, 'all' => 3], $page->instance()->statusCounts());

        $page->set('status', 'resigned')->assertSee('60004')->assertDontSee('60002');
        $page->set('status', 'probation')->assertSee('60003')->assertDontSee('60002');

        // โครงการใหม่ที่ยังไม่มีคน: เห็นในแถบ และบอกให้ย้ายคนเข้า
        $page->call('pick', (string) $this->newProject->id)->assertSet('status', 'probation')->set('status', 'working')
            ->assertSee('ยังไม่มีคนในหน่วยงานนี้');
    }

    public function test_search_looks_across_every_department_and_status(): void
    {
        $this->actingAs($this->user('hr'));

        $page = Livewire::withQueryParams(['department' => (string) $this->office->id])->test(ListEmployees::class)
            ->assertSee('60001')->assertDontSee('60002');

        $page->set('q', 'สมชาย ใจดี')->assertSee('60002')->assertSee('โรงแรมเก่า')->assertDontSee('60001');
        $page->set('q', 'ชาย')->assertSee('60002');           // ชื่อเล่น
        $page->set('q', 'วิศวกร')->assertSee('60002');         // ตำแหน่ง
        $page->set('q', '60004')->assertSee('ลาออก')->assertSee('พ้นสภาพ');
        $page->set('q', 'ไม่มีคนนี้')->assertSee('ไม่พบ');
        $page->call('clearSearch')->assertSee('60001')->assertDontSee('60002');
    }

    public function test_move_in_moves_people_keeps_history_and_site_follows(): void
    {
        $hr = $this->user('hr');
        $this->actingAs($hr);
        $other = Employee::where('employee_code', '60001')->sole();

        Livewire::withQueryParams(['department' => (string) $this->newProject->id, 'edit' => 1])->test(ListEmployees::class)
            ->callAction('moveIn', data: ['employees' => [$this->engineer->id, $other->id], 'effective_date' => '2026-12-01', 'note' => 'เริ่มโครงการใหม่'])
            ->assertHasNoFormErrors()
            ->assertSee('60002')->assertSee('60001');

        $this->engineer->refresh();
        $this->assertSame([$this->newProject->id, $this->newProject->site_id], [$this->engineer->department_id, $this->engineer->site_id]);
        $this->assertSame($this->newProject->id, $other->fresh()->department_id);
        $this->assertSame($this->newProject->site_id, $other->fresh()->site_id); // ไซต์เดิมตรงกับหน่วยงานเดิม (ว่างทั้งคู่) → ตามหน่วยงานใหม่

        $move = DepartmentMove::where('employee_id', $this->engineer->id)->sole();
        $this->assertSame(
            [$this->oldProject->id, $this->newProject->id, '2026-12-01', 'manual', 'เริ่มโครงการใหม่', $hr->id],
            [$move->from_department_id, $move->to_department_id, $move->effective_date->toDateString(), $move->source, $move->note, $move->created_by],
        );
        $this->assertSame(2, DepartmentMove::count());

        // แท็บตำแหน่งงานของคนนั้นแสดงประวัติ
        Livewire::test(EmployeeJob::class, ['record' => $this->engineer->id])->assertOk()
            ->assertSee('ประวัติการย้ายหน่วยงาน')->assertSeeInOrder(['01/12/2569', 'โรงแรมเก่า', 'คอนโดใหม่', 'เริ่มโครงการใหม่']);
    }

    public function test_changing_department_anywhere_is_recorded_once(): void
    {
        $this->actingAs($this->user('hr'));

        $this->engineer->update(['phone' => '0800000000']);
        $this->assertSame(0, DepartmentMove::count());         // แก้อย่างอื่นไม่นับเป็นการย้าย

        $this->engineer->update(['department_id' => $this->office->id]);
        $move = DepartmentMove::sole();
        $this->assertSame([$this->oldProject->id, $this->office->id, '2026-12-03', 'manual'], [$move->from_department_id, $move->to_department_id, $move->effective_date->toDateString(), $move->source]);

        $this->assertFalse($this->engineer->moveTo($this->office));  // อยู่ที่เดิม = ไม่มีประวัติใหม่
        $this->assertSame(1, DepartmentMove::count());
    }

    public function test_view_pages_offer_a_shortcut_to_edit_for_those_who_can_edit(): void
    {
        $this->actingAs($this->user('hr'));
        Livewire::test(ListEmployees::class)->assertActionVisible('editMode');
        Livewire::withQueryParams(['edit' => 1])->test(ListEmployees::class)->assertActionHidden('editMode');
        Livewire::test(EmployeeJob::class, ['record' => $this->engineer->id])->assertActionVisible('edit');

        $this->actingAs($this->user('manager', $this->engineer));
        Livewire::test(ListEmployees::class)->assertActionHidden('editMode');
    }

    public function test_limited_scope_user_sees_only_own_people_and_cannot_move(): void
    {
        $boss = Employee::create(['employee_code' => '50001', 'first_name' => 'หัวหน้า', 'department_id' => $this->oldProject->id]);
        $this->engineer->update(['manager_id' => $boss->id]);
        $this->actingAs($this->user('manager', $boss));

        $page = Livewire::test(ListEmployees::class)->assertOk()
            ->assertSee('50001')->assertSee('60002')
            ->assertDontSee('60001')->assertDontSee('ฝ่ายต้นทุน')->assertDontSee('คอนโดใหม่')
            ->assertDontSee('เพิ่มหน่วยงาน');

        $page->call('pick', (string) $this->oldProject->id)->assertDontSee('ย้ายคนเข้า')->assertActionHidden('moveIn');
        // หน่วยงานนอกขอบเขตข้อมูล = กลับไปทุกหน่วยงาน
        $page->call('pick', (string) $this->office->id)->assertSet('department', '');
    }
}
