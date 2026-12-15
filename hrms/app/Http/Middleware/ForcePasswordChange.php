<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** บัญชีที่ HR/IT ตั้งรหัสให้ (must_change_password) ใช้งานอะไรไม่ได้จนกว่าจะตั้งรหัสใหม่ที่หน้าโปรไฟล์ */
class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->must_change_password
            && ! $request->routeIs('filament.admin.auth.profile', 'filament.admin.auth.logout')
            && ! $request->is('livewire/*')) {
            Notification::make()->title('กรุณาตั้งรหัสผ่านใหม่ก่อนใช้งาน')->warning()->send();

            return redirect(Filament::getPanel('admin')->getProfileUrl());
        }

        return $next($request);
    }
}
