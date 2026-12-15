<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\RolePolicy;
use App\Services\WorkSchedule;
use App\Support\HrRules;
use Filament\Forms\Components\FileUpload;
use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // กฎบริษัท: อ่านค่าตั้งครั้งเดียวต่อ request
        $this->app->singleton(HrRules::class);
        $this->app->singleton(WorkSchedule::class);
    }

    public function boot(): void
    {
        // ตัวช่วยแสดงผลของหน้า LIFF ทุกหน้า: วันลาเศษส่วน → "วัน ชม. นาที" (1 วัน = 8 ชม. ข้อกำหนด 9.1) และวันที่แบบไทย
        View::composer('liff.*', function ($view) {
            $thai = fn ($date, string $format = 'dd D MMM') => Carbon::parse($date)->locale('th')->isoFormat($format);
            $view->with([
                'num' => function ($days) {
                    $minutes = (int) round((float) $days * 480);
                    $parts = array_filter([intdiv($minutes, 480).' วัน' => intdiv($minutes, 480), intdiv($minutes % 480, 60).' ชม.' => intdiv($minutes % 480, 60), ($minutes % 60).' นาที' => $minutes % 60]);

                    return $parts ? implode(' ', array_keys($parts)) : '0 วัน';
                },
                'thai' => $thai,
                'range' => fn ($from, $to) => Carbon::parse($from)->isSameDay($to) ? $thai($from) : $thai($from).' – '.$thai($to),
            ]);
        });

        // ธีม "ตารางงาน" — CSS ธรรมดา ไม่ต้อง build (โฮสต์ไม่มี Node); publish ด้วย `php artisan filament:assets`
        // ชื่อไฟล์ที่ publish มี hash ของเนื้อหา → แก้ CSS เมื่อไร URL เปลี่ยน เบราว์เซอร์ไม่ค้างไฟล์เก่า
        // (เดิมใช้ชื่อคงที่ pb-theme.css?v=<เวอร์ชัน Filament> ทำให้หน้าใหม่ขึ้นแบบไม่มีสไตล์จนกว่าจะล้าง cache)
        $theme = resource_path('css/pb-theme.css');
        $dateJs = resource_path('js/pb-date.js'); // ตัวเลือกวันที่ (ดู components/date-nav)
        FilamentAsset::register([
            Css::make('pb-theme-'.substr((string) @md5_file($theme), 0, 8), $theme),
            Js::make('pb-date-'.substr((string) @md5_file($dateJs), 0, 8), $dateJs),
        ]);

        // ช่องอัปโหลด: ข้อความของ FilePond เป็นอังกฤษโดยกำเนิด
        FileUpload::configureUsing(fn (FileUpload $upload) => $upload
            ->placeholder('แตะเพื่อเลือกไฟล์ หรือลากไฟล์มาวางที่นี่')
            ->uploadingMessage('กำลังอัปโหลด…'));

        // หน้าว่างของทุกตาราง: บอกว่าทำอะไรต่อได้ (มาสคอตขึ้นเองเมื่อมีไฟล์ — ดู pb-theme.css)
        Table::configureUsing(fn (Table $table) => $table
            ->emptyStateHeading('ยังไม่มีรายการ')
            ->emptyStateDescription('ถ้าใช้ตัวกรองอยู่ ลองล้างตัวกรอง — หรือกดปุ่มเพิ่มด้านบนเพื่อสร้างรายการแรก')
            ->emptyStateIcon('heroicon-o-inbox'));

        // super_admin ผ่านทุกสิทธิ์ (ยกเว้นที่ policy ตอบ false ชัดเจนไม่ได้ — before มาก่อนเสมอ)
        Gate::before(fn (User $user, string $ability) => $user->hasRole('super_admin') ? true : null);

        Gate::policy(Role::class, RolePolicy::class);

        // IT สลับดูหน้าจอเป็น role อื่น (ปุ่มมุมบนขวา → route view-as): สวม role นั้นในหน่วยความจำเท่านั้น ไม่แก้ role จริง
        // และดูได้อย่างเดียว — กันทุกคำสั่งเขียนฐานข้อมูลที่จุดเดียว (ยกเว้น session/cache/ออกจากระบบ)
        Event::listen(Authenticated::class, function (Authenticated $event) {
            if (! ($role = session('view_as')) || ! $event->user instanceof User) {
                return;
            }
            if (! $event->user->roles()->where('name', 'super_admin')->exists()) {
                session()->forget('view_as');

                return;
            }
            $event->user->setRelation('roles', Role::where('name', $role)->get());
            DB::beforeExecuting(fn (string $sql) => abort_if(
                session('view_as') && preg_match('/^\s*(insert|update|delete|replace)\b/i', $sql) && ! preg_match('/\b(sessions|cache|cache_locks|remember_token)\b/', $sql),
                403, 'โหมดดูสิทธิ: ดูได้อย่างเดียว — กลับเป็นผู้ดูแลระบบ (IT) ก่อนจึงจะบันทึกได้'
            ));
        });
    }
}
