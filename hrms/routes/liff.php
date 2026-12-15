<?php

use App\Http\Controllers\Liff\ApprovalController;
use App\Http\Controllers\Liff\DocumentController;
use App\Http\Controllers\Liff\FormController;
use App\Http\Controllers\Liff\LeaveController;
use App\Http\Controllers\Liff\NewsController;
use App\Http\Controllers\Liff\TimeController;
use App\Http\Controllers\Liff\WelfareController;
use App\Http\Controllers\LiffController;
use App\Http\Middleware\LiffEmployee;
use App\Models\EmployeeForm;
use Illuminate\Support\Facades\Route;

// หน้าจอของพนักงานใน LINE (LIFF) — ACME-HRMS เสิร์ฟเองและตรวจ ID token กับ LINE เอง (docs/liff-api.md)
Route::prefix('liff')->name('liff.')->middleware(['web', 'throttle:120,1'])->group(function () {
    Route::get('/', [LiffController::class, 'entry'])->name('entry');
    Route::post('session', [LiffController::class, 'session'])->name('session');
    Route::get('idle', [LiffController::class, 'idle'])->name('idle');
    Route::get('link', [LiffController::class, 'showLink'])->name('link');
    Route::post('link', [LiffController::class, 'link']);
    Route::get('privacy', [LiffController::class, 'privacy'])->name('privacy');

    Route::middleware(LiffEmployee::class)->group(function () {
        Route::get('consent', [LiffController::class, 'consentForm'])->name('consent');
        Route::post('consent', [LiffController::class, 'consent'])->name('consent.store');
        Route::get('home', [LiffController::class, 'home'])->name('home');
        Route::get('me', [LiffController::class, 'me'])->name('me');
        Route::get('me/calendar', [LiffController::class, 'calendar'])->name('calendar');
        Route::get('holidays', [LiffController::class, 'holidays'])->name('holidays');
        Route::get('me/stats', [LiffController::class, 'stats'])->name('stats');
        Route::get('me/history', [LiffController::class, 'history'])->name('history');

        // แบบฟอร์มประวัติ (ข้อกำหนด 3.7) และลดหย่อนภาษี (ข้อกำหนด 17)
        foreach (['profile' => 'me/profile', 'tax' => 'tax'] as $form => $path) {
            $sections = array_keys(EmployeeForm::FORMS[$form]);
            Route::get($path, [FormController::class, 'index'])->defaults('form', $form)->name($form);
            Route::get("{$path}/{section}", [FormController::class, 'edit'])->defaults('form', $form)->whereIn('section', $sections)->name("{$form}.edit");
            Route::post("{$path}/{section}", [FormController::class, 'update'])->defaults('form', $form)->whereIn('section', $sections);
        }
        Route::post('tax-confirm', [FormController::class, 'confirmTax'])->name('tax.confirm');
        Route::get('me/documents', [DocumentController::class, 'index'])->name('documents');
        Route::post('me/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::post('me/documents/{document}/cancel', [DocumentController::class, 'cancel'])->whereNumber('document')->name('documents.cancel');

        Route::get('leave', [LeaveController::class, 'index'])->name('leave');
        Route::get('leave/new', [LeaveController::class, 'create'])->name('leave.new');
        Route::post('leave/new', [LeaveController::class, 'check'])->name('leave.check'); // หน้าแรกมีไฟล์แนบ → POST แล้ว redirect ไปหน้าสรุป
        Route::post('leave', [LeaveController::class, 'store'])->name('leave.store');
        Route::post('leave/{leave}/attach', [LeaveController::class, 'attach'])->name('leave.attach');

        Route::get('time', [TimeController::class, 'index'])->name('time');
        Route::get('time/adjust', [TimeController::class, 'adjustForm'])->name('adjust');
        Route::post('time/adjust', [TimeController::class, 'adjustStore']);
        Route::get('time/ot', [TimeController::class, 'otForm'])->name('ot');
        Route::post('time/ot', [TimeController::class, 'otStore']);
        Route::post('time/ot/{ot}/consent', [TimeController::class, 'consent'])->name('ot.consent');

        Route::get('time/checkin', [TimeController::class, 'checkinForm'])->name('checkin');
        Route::post('time/checkin', [TimeController::class, 'checkinStore']);
        Route::get('time/face', [TimeController::class, 'faceForm'])->name('face');
        Route::post('time/face', [TimeController::class, 'faceStore']);

        Route::get('news', [NewsController::class, 'index'])->name('news');
        Route::get('news/{id}', [NewsController::class, 'show'])->whereNumber('id')->name('news.show');
        Route::post('news/{id}/ack', [NewsController::class, 'acknowledge'])->whereNumber('id')->name('news.ack');
        Route::get('welfare', [WelfareController::class, 'index'])->name('welfare');
        Route::post('welfare/loan', [WelfareController::class, 'store'])->name('loan.store');
        Route::post('welfare/loan/{loan}/cancel', [WelfareController::class, 'cancel'])->name('loan.cancel');
        Route::post('welfare/guarantor/{guarantor}', [WelfareController::class, 'respond'])->name('loan.respond');
        Route::post('welfare/guarantor/{guarantor}/replace', [WelfareController::class, 'replace'])->name('loan.replace');
        Route::get('n/{notification}', [LiffController::class, 'openNotification'])->whereNumber('notification')->name('notification');
        Route::get('scan/{check}/{answer}', [TimeController::class, 'answerScan'])->whereNumber('check')->whereIn('answer', ['yes', 'no'])->name('scan.answer');
        Route::get('soon/{page}', [LiffController::class, 'soon'])->name('soon');

        Route::get('approve', [ApprovalController::class, 'index'])->name('approve');
        Route::get('hr', [ApprovalController::class, 'hr'])->name('hr');
        Route::get('approve/ot', [TimeController::class, 'emergencyForm'])->name('ot.emergency');
        Route::post('approve/ot', [TimeController::class, 'emergencyStore']);
        Route::post('requests/ot/approve-all', [ApprovalController::class, 'approveAllOt'])->name('ot.approveAll');
        Route::post('requests/{kind}/{id}/decide', [ApprovalController::class, 'decide'])->whereNumber('id')->name('decide');
        Route::post('requests/{kind}/{id}/cancel', [ApprovalController::class, 'cancel'])->whereNumber('id')->name('cancel');
    });
});
