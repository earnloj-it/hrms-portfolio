<?php

use App\Support\ProfileNotices;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::group([], __DIR__.'/../routes/iclock.php');
            Route::group([], __DIR__.'/../routes/liff.php');
            Route::group([], __DIR__.'/../routes/legacyhr.php'); // ชั่วคราว: เส้นดึงข้อมูล LegacyHR
        },
    )
    // เตือนแบบฟอร์มประวัติ N57/N58 (ข้อกำหนด 3.7) — งานตามเวลาอื่นอยู่ใน routes/console.php
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->call(fn () => ProfileNotices::incomplete())->dailyAt('09:00')->name('notify:profile-incomplete')->withoutOverlapping();
        $schedule->call(fn () => ProfileNotices::licenses())->dailyAt('09:05')->name('notify:license-expiry')->withoutOverlapping();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
