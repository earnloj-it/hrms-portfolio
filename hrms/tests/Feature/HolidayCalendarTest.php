<?php

namespace Tests\Feature;

use App\Filament\Pages\LeaveCalendar;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\HolidayMove;
use App\Models\User;
use App\Models\WorkScheduleDay;
use App\Services\WorkSchedule;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** วันหยุดประจำปีรวมอยู่ในหน้าปฏิทินลา: แผงรายการของปี, เพิ่ม/แก้/ลบ, ย้ายวันหยุดรายคน */
class HolidayCalendarTest extends TestCase
{
    use RefreshDatabase;

    private Employee $a;

    private Employee $b;

    private Employee $c;

    private Holiday $father;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
        CarbonImmutable::setTestNow('2026-12-03 10:00:00');
        $this->seed(RolePermissionSeeder::class);

        $office = Department::create(['code' => 'D003', 'name' => 'ฝ่ายต้นทุน', 'type' => 'office']);
        $project = Department::create(['code' => 'D018', 'name' => 'ฝ่ายก่อสร้างโครงการ โรงแรมเก่า', 'type' => 'project']);
        $this->a = Employee::create(['employee_code' => '60001', 'first_name' => 'หนึ่ง', 'nickname' => 'เอ', 'department_id' => $project->id]);
        $this->b = Employee::create(['employee_code' => '60002', 'first_name' => 'สอง', 'department_id' => $project->id]);
        $this->c = Employee::create(['employee_code' => '60003', 'first_name' => 'สาม', 'department_id' => $office->id]);

        $this->father = Holiday::create(['date' => '2026-12-05', 'name' => 'วันพ่อแห่งชาติ', 'type' => 'public']);
        Holiday::create(['date' => '2026-12-30', 'name' => 'วันสิ้นปี', 'type' => 'company']);
        Holiday::create(['date' => '2027-01-01', 'name' => 'วันขึ้นปีใหม่', 'type' => 'public']);
    }

    private function user(string $role, ?Employee $employee = null): User
    {
        $user = User::factory()->create(['employee_id' => $employee?->id]);
        $user->assignRole($role);

        return $user;
    }

    private function kind(Employee $employee, string $date): string
    {
        app(WorkSchedule::class)->forget();

        return app(WorkSchedule::class)->kind($employee, CarbonImmutable::parse($date), null, Holiday::whereDate('date', $date)->exists());
    }

    public function test_holidays_of_the_year_sit_beside_the_leave_calendar(): void
    {
        $this->actingAs($this->user('hr'));

        // ลิงก์หน้าวันหยุดเดิมพามาหน้านี้
        $this->get('/admin/holidays')->assertRedirect('/admin/leave-calendar');
        $this->get('/admin/holidays/create')->assertRedirect('/admin/leave-calendar');

        $this->get('/admin/leave-calendar?month=2026-12')->assertOk()->assertDontSee('เพิ่มวันหยุด');   // โหมดดู: ไม่มีปุ่มแก้
        $this->get('/admin/leave-calendar?month=2026-12&edit=1')->assertOk()
            ->assertSee('ปฏิทินลาและวันหยุด')
            ->assertSeeInOrder(['วันหยุดประจำปี', '2 วัน', '2569', 'เพิ่มวันหยุด', 'ธันวาคม', 'วันพ่อแห่งชาติ', 'วันสิ้นปี', 'บริษัท', 'ย้ายวันหยุด'])
            ->assertSeeHtml('pb-month-hol');
        // แผงแสดงเฉพาะวันหยุดของปีที่กำลังดู
        $this->get('/admin/leave-calendar?month=2026-06')->assertOk()->assertSee('วันพ่อแห่งชาติ')->assertDontSee('วันขึ้นปีใหม่');

        Livewire::withQueryParams(['month' => '2026-12'])->test(LeaveCalendar::class)
            ->call('shiftYear', 1)->assertSet('month', '2027-12')->assertSee('วันขึ้นปีใหม่')->assertSee('2570')
            ->call('goMonth', 1)->assertSet('month', '2027-01')
            ->call('shiftYear', 1)->assertSee('ปี 2571 ยังไม่ได้ตั้งวันหยุด');
    }

    public function test_add_edit_and_delete_a_holiday_from_the_panel(): void
    {
        $this->actingAs($this->user('hr'));
        Livewire::withQueryParams(['month' => '2026-12'])->test(LeaveCalendar::class)->assertActionHidden('addHoliday');   // โหมดดู: ไม่มีปุ่มแก้
        $page = Livewire::withQueryParams(['month' => '2026-12', 'edit' => 1])->test(LeaveCalendar::class);

        $page->callAction('addHoliday', data: ['date' => '2026-12-28', 'name' => 'หยุดพิเศษสิ้นปี', 'type' => 'company'])->assertHasNoFormErrors()
            ->assertSee('หยุดพิเศษสิ้นปี');
        $added = Holiday::whereDate('date', '2026-12-28')->sole();
        $this->assertSame(['หยุดพิเศษสิ้นปี', 'company'], [$added->name, $added->type]);

        // วันเดียวกันมีวันหยุดซ้ำไม่ได้ ทั้งตอนเพิ่มและตอนแก้
        $page->callAction('addHoliday', data: ['date' => '2026-12-05', 'name' => 'ซ้ำ', 'type' => 'public'])->call('unmountAction');   // หน้าต่างค้างไว้ให้แก้ — ปิดเอง
        $page->callAction('editHoliday', data: ['date' => '2026-12-30', 'name' => 'ชนวันสิ้นปี', 'type' => 'company'], arguments: ['id' => $added->id])->call('unmountAction');
        $this->assertSame(4, Holiday::count());
        $this->assertSame('2026-12-28', $added->fresh()->date->toDateString());

        // ย้ายวันหยุดทั้งบริษัท = แก้วันที่
        $page->callAction('editHoliday', data: ['date' => '2026-12-29', 'name' => 'หยุดพิเศษ', 'type' => 'public'], arguments: ['id' => $added->id])->assertHasNoFormErrors();
        $this->assertSame(['2026-12-29', 'หยุดพิเศษ', 'public'], [$added->fresh()->date->toDateString(), $added->fresh()->name, $added->fresh()->type]);

        $page->callAction('editHoliday', data: ['date' => '2026-12-29', 'name' => 'หยุดพิเศษ', 'type' => 'public'], arguments: ['id' => $added->id, 'remove' => true])
            ->assertDontSee('หยุดพิเศษ');
        $this->assertNull(Holiday::find($added->id));
    }

    public function test_moving_a_holiday_for_chosen_people_changes_their_schedule_only(): void
    {
        $this->actingAs($hr = $this->user('hr'));
        $this->assertSame(['holiday', 'work', 'off', 'work'], [$this->kind($this->a, '2026-12-05'), $this->kind($this->a, '2026-12-28'), $this->kind($this->a, '2026-12-27'), $this->kind($this->a, '2026-12-29')]);

        $page = Livewire::withQueryParams(['month' => '2026-12', 'edit' => 1])->test(LeaveCalendar::class);
        // เสาร์ 5 (วันพ่อ) → จันทร์ 28 สองคน, อาทิตย์ 27 → อังคาร 29 คนเดียว
        $page->callAction('moveHoliday', data: ['from_date' => '2026-12-05', 'to_date' => '2026-12-28', 'employees' => [$this->a->id, $this->b->id], 'note' => 'หยุดยาวสิ้นปี'])->assertHasNoFormErrors();
        $page->callAction('moveHoliday', data: ['from_date' => '2026-12-27', 'to_date' => '2026-12-29', 'employees' => [$this->a->id]])->assertHasNoFormErrors();

        $this->assertSame(['work', 'holiday', 'work', 'off'], [$this->kind($this->a, '2026-12-05'), $this->kind($this->a, '2026-12-28'), $this->kind($this->a, '2026-12-27'), $this->kind($this->a, '2026-12-29')]);
        $this->assertSame(['work', 'holiday', 'off', 'work'], [$this->kind($this->b, '2026-12-05'), $this->kind($this->b, '2026-12-28'), $this->kind($this->b, '2026-12-27'), $this->kind($this->b, '2026-12-29')]);
        $this->assertSame(['holiday', 'work'], [$this->kind($this->c, '2026-12-05'), $this->kind($this->c, '2026-12-28')]);   // คนที่ไม่ได้เลือก = ตามปกติ
        $this->assertSame(0, WorkScheduleDay::whereNotNull('source')->count());                                              // source ว่าง = เส้นดึง LegacyHR ไม่ทับ

        $first = HolidayMove::orderBy('id')->first();
        $this->assertSame(['2026-12-05', '2026-12-28', 'หยุดยาวสิ้นปี', $hr->id, 2], [$first->from_date->toDateString(), $first->to_date->toDateString(), $first->note, $first->created_by, $first->employees()->count()]);

        // ปฏิทินและแผงบอกว่าวันไหนมีคนย้ายวันหยุดกี่คน
        $page->assertSeeHtml('ย้ายไปหยุด จ. 28 ธ.ค. <b>2 คน</b>')->assertSeeHtml('หยุดแทน ส. 5 ธ.ค. <b>2 คน</b>')->assertSeeHtml('หยุดแทน อา. 27 ธ.ค. <b>1 คน</b>')
            ->assertSee('ส. 5 ธ.ค. → จ. 28 ธ.ค.')->assertSee('หยุดยาวสิ้นปี');

        // ตารางงานเดิมที่บอกการย้ายอยู่แล้ว (เช่นจาก LegacyHR) ใช้ติ๊กชื่อให้ได้
        $this->assertEqualsCanonicalizing([$this->a->id, $this->b->id], $page->instance()->scheduledSwap('2026-12-05', '2026-12-28'));
        $this->assertSame([], $page->instance()->scheduledSwap('2026-12-05', null));

        // แก้รายชื่อ: เอาคนที่สองออก → คนนั้นกลับไปหยุดตามปกติ
        $page->callAction('editMove', data: ['from_date' => '2026-12-05', 'to_date' => '2026-12-28', 'employees' => [$this->a->id], 'note' => 'หยุดยาวสิ้นปี'], arguments: ['id' => $first->id])->assertHasNoFormErrors();
        $this->assertSame(['holiday', 'work'], [$this->kind($this->b, '2026-12-05'), $this->kind($this->b, '2026-12-28')]);
        $this->assertSame(['work', 'holiday'], [$this->kind($this->a, '2026-12-05'), $this->kind($this->a, '2026-12-28')]);
        $this->assertSame(2, HolidayMove::count());

        // ยกเลิกการย้าย → ตารางกลับเป็นปกติ
        $kept = HolidayMove::whereDate('from_date', '2026-12-05')->sole();
        $page->callAction('editMove', data: ['from_date' => '2026-12-05', 'to_date' => '2026-12-28', 'employees' => [$this->a->id]], arguments: ['id' => $kept->id, 'remove' => true]);
        $this->assertSame(['holiday', 'work', 'work', 'off'], [$this->kind($this->a, '2026-12-05'), $this->kind($this->a, '2026-12-28'), $this->kind($this->a, '2026-12-27'), $this->kind($this->a, '2026-12-29')]);
        $this->assertSame(1, HolidayMove::count());
        $page->assertDontSee('ส. 5 ธ.ค. → จ. 28 ธ.ค.');
    }

    public function test_viewer_without_holiday_rights_sees_the_list_but_cannot_change_it(): void
    {
        HolidayMove::apply('2026-12-05', '2026-12-28', [$this->a->id, $this->c->id], null, null);
        $boss = Employee::create(['employee_code' => '50001', 'first_name' => 'หัวหน้า', 'department_id' => $this->a->department_id]);
        $this->a->update(['manager_id' => $boss->id]);
        $this->actingAs($this->user('manager', $boss));

        Livewire::withQueryParams(['month' => '2026-12'])->test(LeaveCalendar::class)->assertOk()
            ->assertSee('วันหยุดประจำปี')->assertSee('วันพ่อแห่งชาติ')
            ->assertSeeHtml('ย้ายไปหยุด จ. 28 ธ.ค. <b>1 คน</b>')        // นับเฉพาะคนในขอบเขตข้อมูลของตัวเอง
            ->assertDontSee('เพิ่มวันหยุด')->assertDontSeeHtml("mountAction('editHoliday'")->assertDontSeeHtml("mountAction('moveHoliday'")
            ->assertActionHidden('addHoliday')->assertActionHidden('moveHoliday')->assertActionHidden('editHoliday', ['id' => $this->father->id]);
    }
}
