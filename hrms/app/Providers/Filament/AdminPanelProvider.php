<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Http\Middleware\ForcePasswordChange;
use Filament\FontProviders\GoogleFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    private const PB_BLUE = [
        50 => '#E6F5FB', 100 => '#CDEAF5', 200 => '#A9DDF0', 300 => '#6FC6E4', 400 => '#2FAAD3', 500 => '#0E8FBF',
        600 => '#0878A4', 700 => '#06658A', 800 => '#07516E', 900 => '#0A4359', 950 => '#062B3A',
    ];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            ->brandName('ACME HR')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2.25rem')
            ->favicon(file_exists(public_path('images/acme-mark.png')) ? asset('images/acme-mark.png') : asset('images/acme-mark-fallback.svg'))
            // ภาษาภาพ "ตารางงาน" — ดู DESIGN.md: ฟ้า PB เป็นสีเดียวที่ทำงาน, พื้นสว่างเสมอ (ใช้กลางแดด) จึงปิดโหมดมืด
            ->colors([
                // สเกลฟ้า PB กำหนดเอง: 600 = pb-deep (#0878A4) ที่ Filament ใช้กับปุ่มหลัก → ตัวหนังสือขาวคอนทราสต์ ≥ 4.5:1
                'primary' => self::PB_BLUE,
                'info' => self::PB_BLUE,
                'success' => Color::hex('#1B7F4B'),
                'warning' => Color::hex('#B45309'),
                'danger' => Color::hex('#B42318'),
                'gray' => Color::Slate,
            ])
            ->font('Anuphan', provider: GoogleFontProvider::class)
            ->darkMode(false)
            ->sidebarWidth('15rem')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => view('filament.login-hello'))
            // PWA (manifest/theme-color/apple icon) + ตัวแปรมาสคอต — ดู resources/views/filament/head.blade.php
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.edit-banner'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.view-as'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.head'))
            // เมนูตามแบบหน้าจอ ธ.ค. 2569: งานประจำวัน → ดูข้อมูล (อ่านอย่างเดียว) → แก้ไขข้อมูล → ตั้งค่า
            ->navigationGroups(['ฝ่ายบริหาร', 'งานประจำวัน', 'ดูข้อมูล: เวลาและการลา', 'ดูข้อมูล: พนักงาน', 'แก้ไขข้อมูล', 'ตั้งค่า'])
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                ForcePasswordChange::class,
            ]);
    }
}
