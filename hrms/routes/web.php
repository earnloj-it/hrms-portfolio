<?php

use App\Filament\Pages\OrgChart;
use App\Http\Controllers\Liff\NewsController;
use App\Http\Controllers\MagicLoginController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\PayslipPrintController;
use App\Http\Controllers\SelfieController;
use App\Http\Middleware\LiffEmployee;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Route;

// หน้าแรก = หลังบ้าน (ไม่มีเว็บหน้าบ้านแยก)
Route::redirect('/', '/admin');

// หน้า "วันหยุดประจำปี" เดิมรวมเข้าหน้าปฏิทินลาและวันหยุดแล้ว — ลิงก์เก่ายังเปิดได้
Route::redirect('/admin/holidays/{any?}', '/admin/leave-calendar')->where('any', '.*');

Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');
Route::get('/admin/payslips/print', PayslipPrintController::class)->middleware('auth')->name('payslips.print');
Route::get('/admin/org-chart/print', fn () => OrgChart::canAccess() ? view('org-chart.print', OrgChart::tree()) : abort(403))->middleware('auth')->name('org-chart.print');
Route::get('/admin/selfie/{punch}', SelfieController::class)->middleware('auth')->name('selfie.show');

// IT สลับดูหน้าจอเป็น role อื่น (ดูอย่างเดียว) — session view_as มีได้เฉพาะ super_admin (ดู AppServiceProvider); ไม่ส่ง role = กลับเป็น IT
Route::post('/admin/view-as', function () {
    abort_unless(auth()->user()->hasRole('super_admin') || session()->has('view_as'), 403);
    in_array($role = request('role'), User::VIEW_AS_ROLES, true) ? session(['view_as' => $role]) : session()->forget('view_as');

    return redirect('/admin');
})->middleware('auth')->name('view-as');

// เครื่อง dev เท่านั้น (APP_ENV=local + DEMO_AUTOLOGIN=1 จาก deploy/demo-serve.cmd): สลับบัญชีเดโมเพื่อตรวจหน้าตา — production ไม่มี route นี้
if (app()->isLocal() && env('DEMO_AUTOLOGIN')) {
    Route::get('/demo-login/{email}', function (string $email) {
        session()->flush(); // กัน AuthenticateSession เตะออกเมื่อสลับบัญชี (hash รหัสผ่านใน session เป็นของคนก่อน)
        auth()->login(User::where('email', $email)->firstOrFail());

        return redirect('/admin');
    });

    // หน้าจอ LIFF ของพนักงานรหัสนี้โดยไม่ผ่าน LINE — ผูก userId ปลอมให้ในฐานข้อมูลทดลอง (deploy/liff-serve.cmd)
    Route::get('/demo-liff/{code}', function (string $code) {
        $employee = Employee::where('employee_code', $code)->firstOrFail();
        $employee->forceFill(['line_user_id' => $employee->line_user_id ?? 'U'.md5($code)])->save();
        session([LiffEmployee::SESSION_KEY => $employee->line_user_id, 'liff.seen_at' => now()->timestamp]);

        return redirect()->route('liff.home');
    });

    // ภาพร่างหน้าจอ (docs/design/*.html) — เปิดดูผ่านเครื่อง dev เท่านั้น
    Route::get('/demo-mockups/{name}', fn (string $name) => response()->file(base_path("docs/design/{$name}.html")))
        ->where('name', '[a-z0-9-]+');
}
Route::get('/news-file/{id}', [NewsController::class, 'file'])->whereNumber('id')->middleware('signed')->name('news.file');
Route::get('/admin/magic-login/{user}', MagicLoginController::class)->middleware('signed')->name('magic-login');
