<?php

namespace App\Http\Controllers;

use App\Models\PayPeriod;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** หน้าพิมพ์สลิปเงินเดือน: ทั้งเดือน (ทุกคนในขอบเขตข้อมูล) หรือคนเดียว — เฉพาะผู้มีสิทธิ์ salary.view */
class PayslipPrintController
{
    public function __invoke(Request $request, PayrollService $payroll): View
    {
        abort_unless($request->user()->can('salary.view'), 403);
        $month = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', (string) $request->query('month')), null, false) ?: CarbonImmutable::today()->startOfMonth();

        $rows = $payroll->forMonth($request->user(), $month->year, $month->month)
            ->when($request->query('employee'), fn ($rows, $id) => $rows->filter(fn (array $row) => $row['employee']->id === (int) $id))
            // คนที่ยังไม่มีอัตราเงินเดือนไม่มีอะไรให้พิมพ์
            ->filter(fn (array $row) => $row['slip']['salary'] !== null)->values();

        return view('payroll.print', ['rows' => $rows, 'label' => PayPeriod::THAI_MONTHS[$month->month].' '.($month->year + 543)]);
    }
}
