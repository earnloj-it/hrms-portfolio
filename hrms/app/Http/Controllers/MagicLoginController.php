<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * ลิงก์เข้าระบบครั้งเดียว (แทน "ลืมรหัสผ่าน" ที่ต้องมีอีเมล): IT สร้างจาก CLI ให้ผู้ใช้ที่เข้าไม่ได้
 *   php artisan hr:magic-link it@example.com
 * ลิงก์เซ็นด้วย APP_KEY + หมดอายุ 30 นาที + ใช้ได้ครั้งเดียว → พาไปหน้าตั้งรหัสผ่านใหม่ทันที
 */
class MagicLoginController
{
    public const TTL_MINUTES = 30;

    public static function make(User $user): string
    {
        $token = Str::random(40);
        Cache::put("magic-login:{$user->id}", hash('sha256', $token), now()->addMinutes(self::TTL_MINUTES));

        return URL::temporarySignedRoute('magic-login', now()->addMinutes(self::TTL_MINUTES), ['user' => $user->id, 'token' => $token]);
    }

    public function __invoke(Request $request, User $user): RedirectResponse
    {
        $key = "magic-login:{$user->id}";
        $expected = Cache::get($key);

        abort_unless($expected && $user->is_active && hash_equals($expected, hash('sha256', (string) $request->query('token'))), 403, 'ลิงก์นี้ใช้แล้วหรือหมดอายุ');

        Cache::forget($key); // ใช้ครั้งเดียว
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $user->forceFill(['must_change_password' => true])->save();
        Auth::login($user);
        $request->session()->regenerate();

        activity()->performedOn($user)->causedBy($user)->log('เข้าระบบด้วยลิงก์ครั้งเดียว (magic link)');

        return redirect('/admin/profile');
    }
}
