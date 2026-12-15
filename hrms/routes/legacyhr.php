<?php

use App\Legacyhr\BridgeController;
use Illuminate\Support\Facades\Route;

// เส้นดึงข้อมูล LegacyHR รายวัน (ชั่วคราวจนกว่าจะเริ่มใช้ระบบนี้จริง) — วิธีตัดทิ้งอยู่ใน docs/legacyhr-bridge.md
Route::prefix('api/legacyhr')->middleware('throttle:60,1')->group(function () {
    Route::get('status', [BridgeController::class, 'status']);
    Route::post('sync', [BridgeController::class, 'sync']);
});
