<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Pages\Executive\ExecutivePage;
use App\Models\Department;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** IT สลับดูหน้าจอเป็น role อื่น: สิทธิ์เป็นของ role นั้น, ดูได้อย่างเดียว, role จริงไม่เปลี่ยน */
class ViewAsRoleTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $this->seed(RolePermissionSeeder::class);

        return tap(User::factory()->create())->assignRole($role);
    }

    public function test_it_admin_sees_what_the_role_sees_and_cannot_write(): void
    {
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->post('/admin/view-as', ['role' => 'executive'])->assertRedirect('/admin');
        $this->assertSame('executive', session('view_as'));

        // request ถัดไป: โหลดผู้ใช้ใหม่จาก session เหมือนเบราว์เซอร์จริง
        $this->app['auth']->forgetGuards();
        $this->withSession(['view_as' => 'executive'])->actingAs($admin->fresh());

        $this->assertTrue(ExecutivePage::canAccess());
        $this->assertFalse(UserResource::canViewAny());
        $this->assertFalse(auth()->user()->can('employee.view'));

        try {
            Department::create(['code' => 'D9', 'name' => 'ทดลอง']);
            $this->fail('โหมดดูสิทธิต้องบันทึกไม่ได้');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertTrue($admin->fresh()->hasRole('super_admin'));

        // กลับเป็น IT
        $this->post('/admin/view-as')->assertRedirect('/admin');
        $this->assertNull(session('view_as'));
        Department::create(['code' => 'D9', 'name' => 'ทดลอง']);
    }

    public function test_other_roles_cannot_switch(): void
    {
        $hr = $this->user('hr_manager');

        $this->actingAs($hr)->post('/admin/view-as', ['role' => 'executive'])->assertForbidden();

        // session ที่ค้างมาจากคนอื่นก็ไม่มีผล
        $this->app['auth']->forgetGuards();
        $this->withSession(['view_as' => 'executive'])->actingAs($hr->fresh());
        $this->assertTrue(auth()->user()->can('employee.view'));
        $this->assertNull(session('view_as'));
    }
}
