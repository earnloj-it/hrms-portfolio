<?php

use App\Http\Controllers\IclockController;
use Illuminate\Support\Facades\Route;

// ZKTeco device push — ห้ามใส่ auth / CSRF / session (โหลดนอกกลุ่ม web ใน bootstrap/app.php)
Route::prefix('iclock')->group(function () {
    Route::match(['get', 'post'], 'cdata', [IclockController::class, 'cdata']);
    Route::get('getrequest', [IclockController::class, 'getrequest']);
    Route::post('devicecmd', [IclockController::class, 'devicecmd']);
});
