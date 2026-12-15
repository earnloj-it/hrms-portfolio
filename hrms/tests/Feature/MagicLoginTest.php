<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Http\Controllers\MagicLoginController;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class MagicLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_link_logs_in_once_and_forces_password_change(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['must_change_password' => false]);
        $user->assignRole('super_admin');

        $url = MagicLoginController::make($user);

        $this->get($url)->assertRedirect('/admin/profile');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()->must_change_password);
        $this->get('/admin/employees')->assertRedirect('/admin/profile');

        // ใช้ซ้ำไม่ได้ / ปลอมลายเซ็นไม่ได้
        auth()->logout();
        $this->get($url)->assertForbidden();
        $this->get(str_replace('token=', 'token=x', MagicLoginController::make($user)))->assertForbidden();
        $this->get("/admin/magic-login/{$user->id}?token=abc")->assertForbidden();
    }

    public function test_forced_change_does_not_ask_for_current_password(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['must_change_password' => true]);
        $user->assignRole('hr');

        Livewire::actingAs($user)->test(EditProfile::class)
            ->fillForm(['password' => 'NewSecret-12345', 'passwordConfirmation' => 'NewSecret-12345'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('NewSecret-12345', $user->fresh()->password));

        // ปกติ (ไม่ได้ถูกบังคับ) ยังต้องกรอกรหัสปัจจุบัน
        Livewire::actingAs($user->fresh())->test(EditProfile::class)
            ->fillForm(['password' => 'Another-Secret-99', 'passwordConfirmation' => 'Another-Secret-99'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);
    }

    public function test_command_prints_link(): void
    {
        User::factory()->create(['email' => 'it@example.com']);

        $this->artisan('hr:magic-link', ['login' => 'it@example.com'])->expectsOutputToContain('/admin/magic-login/')->assertSuccessful();
        $this->artisan('hr:magic-link', ['login' => 'nobody'])->assertFailed();
    }
}
