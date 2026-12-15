<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveOpeningBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayPeriod;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * กติกาการลา (ค่าเริ่มต้นจาก LegacyHR — docs/02 ข้อ 4)
 * ข้อจำกัด v1: โควตาคิดตามอายุงาน ณ วันที่เริ่มลา เต็มจำนวนต่อปีปฏิทิน (ยังไม่ pro-rate "เฉลี่ยโควตาในปี" และยังไม่ยกยอดสะสม)
 */
class LeaveService
{
    public function __construct(private AttendanceProcessor $processor) {}

    /** จำนวนวันลา = วันทำงานตามตารางรายคน/กะในช่วงนั้น ไม่นับวันหยุดประจำสัปดาห์/นักขัตฤกษ์ */
    public function countDays(Employee $employee, CarbonInterface $start, CarbonInterface $end, string $dayPart = 'full', ?LeaveType $type = null, int $hours = 0): float
    {
        $start = CarbonImmutable::parse($start)->startOfDay();
        $end = CarbonImmutable::parse($end)->startOfDay();

        // ลาคลอด ฯลฯ: นับวันตามปฏิทิน รวมวันหยุด
        if ($type?->count_calendar_days) {
            return $end->lt($start) ? 0.0 : (float) ($start->diffInDays($end) + 1);
        }

        $shift = $this->processor->shiftFor($employee);
        $holidays = Holiday::for($employee)->whereBetween('date', [$start, $end])->pluck('date')->map->toDateString()->flip();

        $days = 0;
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            if (app(WorkSchedule::class)->kind($employee, $date, $shift, $holidays->has($date->toDateString())) === 'work') {
                $days++;
            }
        }

        if ($dayPart === 'hour' && $start->equalTo($end)) {
            return round($days * $hours / (int) HrRules::value('pay_hours_per_day'), 3);
        }

        return $dayPart !== 'full' && $start->equalTo($end) ? $days * 0.5 : (float) $days;
    }

    /** @return array{entitlement: ?float, used: float, pending: float, remaining: ?float} */
    public function balance(Employee $employee, LeaveType $type, int $year, ?int $ignoreRequestId = null): array
    {
        $sum = fn (string $status) => (float) LeaveRequest::where('employee_id', $employee->id)
            ->whereIn('leave_type_id', $type->quotaGroupIds())
            ->where('status', $status)
            ->whereYear('start_date', $year)
            ->when($ignoreRequestId, fn ($q) => $q->whereKeyNot($ignoreRequestId))
            ->sum('days');

        $asOf = CarbonImmutable::create($year, 12, 31)->min(CarbonImmutable::today()->max(CarbonImmutable::create($year, 1, 1)));
        $entitlement = $type->entitlementFor($employee, $asOf);
        $used = $sum('approved');

        // ยอดยกมาจากระบบเดิมของปีนั้น: สิทธิ์ตามที่ระบบเดิมคำนวณ (pro-rate/ยกยอดแล้ว) + วันที่ใช้ไปก่อนย้ายระบบ
        $opening = LeaveOpeningBalance::where('employee_id', $employee->id)->where('year', $year)
            ->whereIn('leave_type_id', $type->quotaGroupIds())->get();
        $used += (float) $opening->sum('used');
        $override = $opening->firstWhere('leave_type_id', $type->quotaOwner()->id)?->entitlement;
        if ($override !== null) {
            $entitlement = $override;
        }
        $pending = $sum('pending');

        return [
            'entitlement' => $entitlement,
            'used' => $used,
            'pending' => $pending,
            'remaining' => $entitlement === null ? null : max(0, $entitlement - $used - $pending),
        ];
    }

    /**
     * ประเภทที่ต้องใช้สิทธิ์ให้หมดก่อนจึงลาประเภทนี้ได้ และยังเหลือสิทธิ์อยู่ — ว่าง = ลาได้
     * มาจาก "ต้องใช้สิทธิ์ประเภทนี้หมดก่อน" ของประเภทการลา (ระเบียบ 5.4.3) + hr.use_after_codes (ลาไม่รับค่าจ้าง: ลากิจและลาพักร้อนต้องหมดก่อน)
     *
     * @return Collection<int, array{type: LeaveType, remaining: float}>
     */
    public function mustUseFirst(Employee $employee, LeaveType $type, int $year, ?int $ignoreRequestId = null): Collection
    {
        $codes = config('hr.use_after_codes')[$type->code] ?? [];

        return collect([$type->useAfterType])->filter()
            ->merge($codes ? LeaveType::whereIn('code', $codes)->where('is_active', true)->get() : [])->unique('id')
            ->map(fn (LeaveType $prior) => ['type' => $prior, 'remaining' => $this->balance($employee, $prior, $year, $ignoreRequestId)])
            ->filter(fn (array $row) => $row['remaining']['entitlement'] !== null && $row['remaining']['remaining'] > 0)
            ->map(fn (array $row) => ['type' => $row['type'], 'remaining' => (float) $row['remaining']['remaining']])->values();
    }

    /**
     * ตรวจคำขอลา — คืนรายการข้อผิดพลาด (ว่าง = ผ่าน)
     * $bypassTiming: HR คีย์ย้อนหลังแทนพนักงานได้ (ไม่ตรวจล่วงหน้า/ย้อนหลัง) แต่ยังตรวจโควตา/วันซ้อน
     */
    public function validate(Employee $employee, LeaveType $type, CarbonInterface $start, CarbonInterface $end, string $dayPart, bool $bypassTiming = false, ?int $ignoreRequestId = null, int $hours = 0): array
    {
        $start = CarbonImmutable::parse($start)->startOfDay();
        $end = CarbonImmutable::parse($end)->startOfDay();
        $today = CarbonImmutable::today();
        $errors = [];

        if ($end->lt($start)) {
            return ['วันที่สิ้นสุดต้องไม่ก่อนวันที่เริ่ม'];
        }
        if ($dayPart !== 'full' && ! $start->equalTo($end)) {
            $errors[] = 'ลาครึ่งวัน/รายชั่วโมงได้เฉพาะการลาวันเดียว';
        }
        if ($dayPart === 'hour') {
            $perDay = (int) HrRules::value('pay_hours_per_day');
            if (! in_array($type->code, config('hr.hourly_leave_codes'), true)) {
                $errors[] = "{$type->name}ลารายชั่วโมงไม่ได้ (เลือกเต็มวันหรือครึ่งวัน)";
            } elseif ($hours < 1 || $hours >= $perDay) {
                $errors[] = 'ลารายชั่วโมงได้ 1–'.($perDay - 1).' ชั่วโมง';
            }
        }
        if ($start->year !== $end->year) {
            $errors[] = 'ลาข้ามปีให้แยกเป็น 2 ใบ (โควตาคิดรายปี)';
        }

        if (PayPeriod::isRangeLocked($start, $end)) {
            $errors[] = 'ช่วงวันที่อยู่ในงวดที่ปิด (ล็อก) แล้ว — ติดต่อ HR';
        }

        $days = $this->countDays($employee, $start, $end, $dayPart, $type, $hours);
        if ($days <= 0) {
            $errors[] = 'ช่วงที่เลือกไม่มีวันทำงาน';
        }

        if (! $bypassTiming) {
            if ($type->block_adjacent_holiday && ($holiday = $this->adjacentHoliday($employee, $start, $end))) {
                $errors[] = "ลาติดกับวันหยุดบริษัทไม่ได้ ({$holiday->name} ".$holiday->date->format('d/m/Y').')';
            }

            // ระเบียบ 5.4.3: ลากิจไม่รับเงินใช้ได้หลังใช้สิทธิ์ลากิจรับเงินหมดแล้ว
            foreach ($this->mustUseFirst($employee, $type, $start->year, $ignoreRequestId) as $prior) {
                $errors[] = "ต้องใช้สิทธิ์ {$prior['type']->name} ให้หมดก่อน (คงเหลือ {$prior['remaining']} วัน)";
            }

            if ($type->retro_days > 0) {
                if ($start->lt($today->subDays($type->retro_days))) {
                    $errors[] = "ยื่นย้อนหลังได้ไม่เกิน {$type->retro_days} วัน";
                }
            } elseif ($start->lt($today->addDays($type->advance_days))) {
                $errors[] = $type->advance_days > 0 ? "ต้องยื่นล่วงหน้าอย่างน้อย {$type->advance_days} วัน" : 'ไม่สามารถยื่นลาย้อนหลังได้';
            }
        }

        if ($type->max_consecutive_days > 0 && $days > $type->max_consecutive_days) {
            $errors[] = "ลาติดต่อกันได้ไม่เกิน {$type->max_consecutive_days} วัน";
        }

        $overlaps = LeaveRequest::where('employee_id', $employee->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
            ->when($ignoreRequestId, fn ($q) => $q->whereKeyNot($ignoreRequestId))
            ->exists();
        if ($overlaps) {
            $errors[] = 'มีใบลาช่วงวันดังกล่าวอยู่แล้ว';
        }

        $balance = $this->balance($employee, $type, $start->year, $ignoreRequestId);
        if ($balance['entitlement'] !== null && $days > $balance['remaining']) {
            $errors[] = $balance['entitlement'] <= 0
                ? 'ยังไม่มีสิทธิ์ลาประเภทนี้ (ตามประเภทพนักงาน/อายุงาน)'
                : "โควตาไม่พอ: คงเหลือ {$balance['remaining']} วัน (สิทธิ์ {$balance['entitlement']} ใช้แล้ว {$balance['used']} รออนุมัติ {$balance['pending']})";
        }

        return $errors;
    }

    /**
     * วันหยุดบริษัท (ตารางวันหยุดประจำปี) ที่อยู่ติดกับช่วงลา — ข้ามวันหยุดประจำสัปดาห์ตามกะก่อนเทียบ
     * เช่น ลาวันเสาร์ แล้ววันจันทร์เป็นวันหยุดบริษัท (อาทิตย์หยุดประจำสัปดาห์) = ติดวันหยุด
     */
    public function adjacentHoliday(Employee $employee, CarbonImmutable $start, CarbonImmutable $end): ?Holiday
    {
        $shift = $this->processor->shiftFor($employee);
        $isOff = fn (CarbonImmutable $date) => $shift ? ! $shift->worksOn($date->dayOfWeekIso) : $date->isSunday();

        foreach ([[$start, -1], [$end, 1]] as [$edge, $step]) {
            $date = $edge->addDays($step);
            for ($i = 0; $i < 7 && $isOff($date) && ! Holiday::for($employee)->whereDate('date', $date)->exists(); $i++) {
                $date = $date->addDays($step);
            }
            if ($holiday = Holiday::for($employee)->whereDate('date', $date)->first()) {
                return $holiday;
            }
        }

        return null;
    }

    /** หลังอนุมัติ/ยกเลิก → คำนวณสรุปเวลาของช่วงนั้นใหม่ให้ใบลาหักล้าง "ขาดงาน" */
    public function reprocess(LeaveRequest $request): void
    {
        $this->processor->processRange($request->start_date, $request->end_date, collect([$request->employee]));
    }
}
