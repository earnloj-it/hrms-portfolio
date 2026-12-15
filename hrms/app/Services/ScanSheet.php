<?php

namespace App\Services;

use App\Legacyhr\BridgeController;
use App\Models\AttendanceCycleSummary;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\OtRequest;
use App\Models\Shift;
use App\Models\User;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * "ตารางเวลา" — อ่านสแกนดิบ + ใบลา + ใบขอ OT เป็นรายคนรายวัน เพื่อ "ดูและตรวจ" ไม่ใช่ตัวคิดเงิน
 * (ตัวคิดเงิน/หักสาย = AttendanceProcessor + LateService + OtPayService ซึ่งไม่เกี่ยวกับคลาสนี้)
 *
 *  - สแกนปกติวันละ 4 ครั้ง: เข้า · พักออก · พักเข้า · ออก (มีสแกนเพิ่มเมื่อทำ OT)
 *  - ต้องตาม = สาย / ออกก่อน / ขาดสแกนเข้า-ออก / ไม่มีสแกน; ขาดสแกนพักเที่ยงแสดงให้เห็นแต่ไม่นับเป็นต้องตาม
 *  - "ไม่มีสแกน" ไม่ใช่คำตัดสินว่าขาดงาน
 *  - OT ตามสแกน = สแกนสุดท้าย − เวลาเลิกกะ ไม่ปัดเศษ และต้องถึงขั้นต่ำ (ค่าตั้ง ot_scan_min_minutes);
 *    มาในวันหยุดแยกเป็น "มาวันหยุด" ไม่รวมใน OT
 *  - วันทำงาน/วันหยุดดูจากตารางรายคนรายวันก่อน (WorkSchedule) ไม่มีจึงใช้วันทำงานของกะ
 */
class ScanSheet
{
    /** สถานะหลักของวัน เรียงตามความสำคัญ; FOLLOW = ต้องตาม */
    public const FOLLOW = ['none', 'part', 'late', 'early'];

    /** สแกนครั้งสุดท้ายของทั้งบริษัทก่อนเวลานี้ = ข้อมูลของวันนั้นยังไม่ครบวัน (นำเข้าระหว่างวัน) */
    private const PARTIAL_BEFORE = 15 * 60;

    private const LUNCH_MARGIN = 30;

    /** ไม่มีสแกนเลยนานเท่านี้ = ไม่ได้ใช้เครื่องสแกน (ผู้บริหาร ฯลฯ) แสดงสีจาง ไม่นับเป็นต้องตาม */
    private const UNUSED_DAYS = 30;

    /** สแกนหลังเที่ยงคืนก่อนเวลานี้ = เลิกงานของวันก่อน (OT ข้ามเที่ยงคืน) */
    private const NIGHT_UNTIL = 4 * 60;

    public function __construct(private AttendanceProcessor $processor, private HrRules $rules, private WorkSchedule $schedule) {}

    /**
     * @return Collection<int, array{employee: Employee, department: string, shift: ?Shift, days: array<string, array>}> เรียงตามหน่วยงาน/รหัส
     */
    public function rows(User $viewer, CarbonImmutable $from, CarbonImmutable $to, ?int $departmentId = null, int|array|null $employeeId = null): Collection
    {
        $to = $to->min(CarbonImmutable::today())->startOfDay();
        $employees = Employee::visibleTo($viewer)->with(['department', 'shift'])
            ->whereNotNull('scan_pin')
            ->where(fn ($query) => $query->where('status', '!=', 'resigned')->orWhereNotNull('end_date'))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $from))
            ->where(fn ($query) => $query->whereNull('start_date')->orWhereDate('start_date', '<=', $to))
            ->when($departmentId, fn ($query) => $query->where('department_id', $departmentId))
            ->when($employeeId, fn ($query) => $query->whereKey($employeeId))
            ->orderBy('employee_code')->get();
        $ids = $employees->pluck('id');

        $this->schedule->preload($ids, $from, $to);
        $context = [
            'punches' => $this->punches($employees, $from, $to),
            'company' => $this->companyDays($from, $to),
            'active_pins' => AttendancePunch::query()->toBase()->whereIn('pin', $employees->pluck('scan_pin'))
                ->whereBetween('punched_at', [$from->subDays(self::UNUSED_DAYS)->toDateTimeString(), $to->endOfDay()->toDateTimeString()])
                ->distinct()->pluck('pin')->flip(),
            // ช่วงยังดึง LegacyHR: คนที่ไม่ได้สแกนเครื่องที่ส่งตรง สแกนจะมาพร้อมรอบดึง (~09:25) — วันที่รอบนั้นยังไม่มา ยังบอกไม่ได้ว่าขาด
            'hs_days' => BridgeController::enabled() ? AttendancePunch::query()->toBase()->where('source', 'legacyhr')
                ->whereBetween('punched_at', [$from->startOfDay()->toDateTimeString(), $to->endOfDay()->toDateTimeString()])
                ->selectRaw('distinct date(punched_at) as d')->pluck('d')->flip() : null,
            'direct_pins' => AttendancePunch::query()->toBase()->whereIn('pin', $employees->pluck('scan_pin'))->where('source', '!=', 'legacyhr')
                ->whereBetween('punched_at', [$from->subDays(self::UNUSED_DAYS)->toDateTimeString(), $to->endOfDay()->toDateTimeString()])
                ->distinct()->pluck('pin')->flip(),
            'holidays' => Holiday::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get()->keyBy(fn (Holiday $h) => $h->date->toDateString()),
            'leaves' => LeaveRequest::with('leaveType')->whereIn('employee_id', $ids)->whereIn('status', ['approved', 'pending'])
                ->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->orderBy('status')->get()->groupBy('employee_id'),
            'ot' => OtRequest::whereIn('employee_id', $ids)->whereIn('status', ['approved', 'pending'])
                ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->get()
                ->groupBy(fn (OtRequest $ot) => $ot->employee_id.'|'.$ot->work_date->toDateString()),
            'ot_min' => (int) $this->rules->get('ot_scan_min_minutes'),
        ];

        return $employees->map(function (Employee $employee) use ($from, $to, $context) {
            $shift = $this->processor->shiftFor($employee);
            $days = [];
            for ($date = $from; $date->lte($to); $date = $date->addDay()) {
                $employed = (! $employee->start_date || $date->gte($employee->start_date->startOfDay()))
                    && (! $employee->end_date || $date->lte($employee->end_date->startOfDay()));
                if ($employed) {
                    $days[$date->toDateString()] = $this->day($employee, $shift, $date, $context);
                }
            }

            return [
                'employee' => $employee,
                'name' => trim("{$employee->first_name} {$employee->last_name}").($employee->nickname ? " ({$employee->nickname})" : ''),
                'department' => $employee->department ? "{$employee->department->code} {$employee->department->name}" : 'ยังไม่ระบุหน่วยงาน',
                'shift' => $shift,
                'days' => $days,
            ];
        })->filter(fn (array $row) => $row['days'] !== [])
            ->sortBy(fn (array $row) => $row['department'].'|'.$row['employee']->employee_code)->values();
    }

    /**
     * สรุปรายคนของงวด: เวลา/ลา ตามรอบตัดยอด (26–25), OT ตามเดือนปฏิทิน (1–สิ้นเดือน — กติกาบริษัท)
     * นาทีสาย = ผลของ LegacyHR ถ้ามียอดยกมา ไม่มีจึงรวมจากสแกน
     */
    public function cycle(User $viewer, int $year, int $month, ?int $departmentId = null, ?int $employeeId = null): Collection
    {
        [$from, $to] = $this->rules->cycle($year, $month);
        $otFrom = CarbonImmutable::create($year, $month, 1);
        $otTo = $otFrom->endOfMonth()->startOfDay();
        $rows = $this->rows($viewer, $from->min($otFrom), $to->max($otTo), $departmentId, $employeeId);
        $carried = AttendanceCycleSummary::where('year', $year)->where('month', $month)
            ->whereIn('employee_id', $rows->pluck('employee.id'))->get()->keyBy('employee_id');

        return $rows->map(function (array $row) use ($from, $to, $otFrom, $otTo, $carried) {
            $inCycle = collect($row['days'])->filter(fn (array $day) => $day['date']->betweenIncluded($from, $to));
            $inMonth = collect($row['days'])->filter(fn (array $day) => $day['date']->betweenIncluded($otFrom, $otTo) && $day['ot'] > 0);
            $flag = fn (string $key) => $inCycle->filter(fn (array $day) => in_array($key, $day['flags'], true))->count();
            $summary = $carried->get($row['employee']->id);
            $sum = [
                'came' => $inCycle->filter(fn (array $day) => $day['scans'] !== [])->count(),
                'late_count' => $flag('late'),
                'late' => $summary ? (int) $summary->late_minutes : (int) $inCycle->sum('late'),
                'late_source' => $summary ? 'legacyhr' : 'scan',
                'part' => $flag('part'),
                'none' => $flag('none'),
                'early' => $flag('early'),
                'leave' => round((float) $inCycle->sum('leave_days'), 3),
                'unused' => $inCycle->where('status', 'unused')->count(),
                'offwork' => $inCycle->where('status', 'offwork')->count(),
                'ot' => (int) $inMonth->sum('ot'),
                'ot_days' => $inMonth->count(),
                'ot_approved' => (int) $inMonth->sum('ot_approved'),
                'ot_unrequested' => $inMonth->where('ot_state', 'missing')->count(),
            ];
            $sum['check'] = $inCycle->filter(fn (array $day) => array_intersect(['none', 'part'], $day['flags']) !== [])->count();

            return [...$row, 'cycle_days' => $inCycle->all(), 'sum' => $sum];
        })->filter(fn (array $row) => $row['cycle_days'] !== [] || $row['sum']['ot'] > 0)->values();
    }

    private function day(Employee $employee, ?Shift $shift, CarbonImmutable $date, array $c): array
    {
        $key = $date->toDateString();
        $scans = $c['punches']["{$employee->scan_pin}|{$key}"] ?? [];
        $companyLast = $c['company'][$key] ?? null;
        $partial = $date->isToday() || $companyLast === null || $companyLast < self::PARTIAL_BEFORE;
        $holiday = ($h = $c['holidays'][$key] ?? null) && $h->appliesTo($employee) ? $h->name : null;
        $kind = $this->schedule->kind($employee, $date, $shift, $holiday !== null);
        $workday = $kind === 'work';
        $holiday = $kind === 'holiday' ? ($holiday ?? 'วันหยุดนักขัตฤกษ์') : null;

        $leaves = collect($c['leaves'][$employee->id] ?? [])->filter(fn (LeaveRequest $l) => $l->start_date->startOfDay()->lte($date) && $l->end_date->startOfDay()->gte($date)
            && ($workday || $l->leaveType?->count_calendar_days));
        $leave = $leaves->firstWhere('status', 'approved');
        $pendingLeave = $leave ? null : $leaves->first();
        $leaveDays = match ($leave?->day_part) {
            null => 0.0,
            'full' => 1.0,
            'hour' => min(1.0, (float) $leave->days),
            default => 0.5,
        };
        $leaveName = $leave ? ($leave->leaveType?->name ?? 'ลา').($leave->day_part === 'full' ? '' : ' '.LeaveRequest::DAY_PARTS[$leave->day_part]) : null;

        $day = [
            'date' => $date, 'status' => 'ok', 'flags' => [], 'text' => 'มาปกติ', 'scans' => array_map(self::clock(...), $scans),
            'in' => null, 'lunch_out' => null, 'lunch_in' => null, 'out' => null,
            'in_missing' => false, 'out_missing' => false, 'lunch_missing' => false,
            'late' => 0, 'early' => 0, 'leave_days' => $leaveDays, 'leave_name' => $leaveName,
            'ot' => 0, 'ot_until' => null, 'ot_state' => null, 'ot_approved' => 0,
        ];
        $day = [...$day, ...$this->place($scans, $shift, $partial)];
        $requests = $c['ot']["{$employee->id}|{$key}"] ?? null;
        $day = [...$day, ...$this->overtime($scans, $shift, $workday, $requests, $partial, $c['ot_min'])];
        // มี OT: "ออก" = สแกนเลิกงานครั้งแรก ส่วนเวลาออกจริงอยู่ในช่อง OT
        if ($day['ot'] > 0 && $shift) {
            $end = self::minutes($shift->end_time);
            $day['out'] = self::clock(collect($scans)->first(fn (int $m) => $m >= $end - 15));
        }

        $set = fn (string $status, string $text, array $flags = []) => [...$day, 'status' => $status, 'text' => $text, 'flags' => $flags];
        $clean = ['in_missing' => false, 'out_missing' => false, 'lunch_missing' => false];

        if (! $workday && $leaveDays < 1) {
            $label = $holiday ?? 'หยุดประจำ';

            return $scans ? [...$set('offwork', 'มาวันหยุด'.($holiday ? " ({$holiday})" : '')), ...$clean] : $set('off', $label);
        }
        if ($leaveDays >= 1) {
            return [...$set('leave', $leaveName.($scans ? ' (มีสแกน)' : '')), ...$clean];
        }
        if (! $employee->requiresScan()) {
            return [...$set($scans ? 'ok' : 'off', 'ไม่ต้องสแกน'), ...$clean];
        }

        if ($scans === []) {
            return match (true) {
                $leave !== null => $set('leave', $leaveName),
                $date->isToday() && $shift && now()->hour * 60 + now()->minute < self::minutes($shift->start_time) => $set('notyet', 'ยังไม่ถึงเวลา'),
                $companyLast === null => $set('nodata', 'ยังไม่มีข้อมูลสแกน'),
                // ไม่เคยสแกนเลย (และไม่ใช่พนักงานใหม่)
                ! $c['active_pins']->has($employee->scan_pin) && $employee->start_date?->lt($date->subDays(self::UNUSED_DAYS)) => $set('unused', 'ไม่มีสแกนเกิน '.self::UNUSED_DAYS.' วัน'),
                $c['hs_days'] !== null && ! $c['hs_days']->has($key) && ! $c['direct_pins']->has($employee->scan_pin) => $set('nodata', 'รอข้อมูลจาก LegacyHR'),
                default => $set('none', 'ไม่มีสแกน'.($pendingLeave ? ' · ใบลารออนุมัติ' : ''), ['none']),
            };
        }

        // ใบลาครึ่งวันที่นำเข้าจาก LegacyHR บางใบระบุเช้า/บ่ายไม่ตรงกับที่มาจริง → ดูจากเวลาที่มา
        $part = $leave?->day_part;
        $noon = $shift?->break_start ? self::minutes($shift->break_start) - self::LUNCH_MARGIN : 12 * 60;
        if (in_array($part, ['am', 'pm'], true) && $day['in'] !== null) {
            $part = self::minutes($day['in']) < $noon ? 'pm' : 'am';
        }
        // สาย / ออกก่อน — ลาครึ่งเช้าไม่นับสาย ลาครึ่งบ่ายไม่นับออกก่อน ลารายชั่วโมงหักล้างนาทีสายก่อน (กติกาเดียวกับ AttendanceProcessor)
        if ($shift) {
            $late = $day['in'] !== null ? self::minutes($day['in']) - self::minutes($shift->start_time) : 0;
            $late = $late > $shift->late_grace_minutes ? $late : 0;
            $early = $day['out'] !== null && $day['ot'] === 0 && ! $partial ? max(0, self::minutes($shift->end_time) - self::minutes($day['out'])) : 0;
            if ($leave?->day_part === 'hour') {
                $excused = (int) round($leaveDays * (int) $this->rules->get('pay_hours_per_day') * 60);
                $used = min($late, $excused);
                $late -= $used;
                $early = max(0, $early - ($excused - $used));
            }
            $day['late'] = $part === 'am' ? 0 : $late;
            $day['early'] = $part === 'pm' ? 0 : $early;
        }
        if ($part === 'am') {
            $day['in_missing'] = false;
        }
        if ($part === 'pm') {
            $day['out_missing'] = false;
        }
        if ($leave) {
            $day['lunch_missing'] = false;
        }

        $issues = array_filter([
            'part' => implode(' · ', array_filter([$day['in_missing'] ? 'ขาดสแกนเข้า' : null, $day['out_missing'] ? 'ขาดสแกนออก' : null])),
            'late' => $day['late'] ? 'สาย' : '',
            'early' => $day['early'] ? "ออกก่อน {$day['early']} นาที" : '',
        ]);
        $suffix = $leaveName ? " · {$leaveName}" : '';
        if ($issues) {
            return [...$day, 'status' => array_key_first($issues), 'flags' => array_keys($issues), 'text' => implode(' · ', $issues).$suffix];
        }

        return [...$day, 'text' => ($partial ? 'เข้างานแล้ว' : 'มาปกติ').$suffix];
    }

    /**
     * เวลา 4 จุดของพนักงานคนเดียวในวันนั้น (การ์ดหน้าแรก LIFF + เตือนลืมลงเวลา) — ยังไม่ปิดวัน จึงไม่ตัดสินว่าขาดจุดไหน
     *
     * @return array{in: ?string, lunch_out: ?string, lunch_in: ?string, out: ?string}
     */
    public function points(Employee $employee, CarbonImmutable $date): array
    {
        $scans = $employee->scan_pin ? $this->punches(collect([$employee]), $date, $date)["{$employee->scan_pin}|{$date->toDateString()}"] ?? [] : [];
        $placed = $this->place($scans, $this->processor->shiftFor($employee), true);

        return ['in' => $placed['in'] ?? null, 'lunch_out' => $placed['lunch_out'] ?? null, 'lunch_in' => $placed['lunch_in'] ?? null, 'out' => $placed['out'] ?? null];
    }

    /** จัดสแกนของวันลงช่อง เข้า / พักออก / พักเข้า / ออก */
    private function place(array $scans, ?Shift $shift, bool $partial): array
    {
        if ($scans === []) {
            return [];
        }
        if (! $shift) {
            return ['in' => self::clock($scans[0]), 'out' => count($scans) > 1 ? self::clock(end($scans)) : null];
        }
        $end = self::minutes($shift->end_time);
        $hasLunch = $shift->break_start && $shift->break_end;
        $lunchFrom = $hasLunch ? self::minutes($shift->break_start) - self::LUNCH_MARGIN : intdiv(self::minutes($shift->start_time) + $end, 2);
        $lunchTo = $hasLunch ? self::minutes($shift->break_end) + self::LUNCH_MARGIN : intdiv(self::minutes($shift->start_time) + $end, 2);
        $inLunch = fn (int $m) => $m >= $lunchFrom && $m <= $lunchTo;

        $first = $scans[0];
        $last = end($scans);
        // เข้า: สแกนแรก ยกเว้นวันที่สแกนแรกเป็นคู่พักเที่ยง (สแกนแรกสองครั้งอยู่ในช่วงพัก = ลืมสแกนเข้า) หรือมีแต่สแกนช่วงเย็น
        $in = match (true) {
            count($scans) >= 2 && $inLunch($first) && $inLunch($scans[1]) => null,
            $first > $lunchTo && (count($scans) === 1 || $first >= $end - 60) => null,
            default => $first,
        };
        // ออก: สแกนสุดท้ายหลังช่วงพักเที่ยง (สแกนสุดท้ายยังอยู่ในช่วงพัก = ลืมสแกนออก / ยังไม่เลิกงาน)
        $out = $last > $lunchTo && $last !== $in ? $last : null;

        $mid = array_values(array_filter($scans, fn (int $m) => $inLunch($m) && $m !== $in && $m !== $out));
        $center = $hasLunch ? intdiv(self::minutes($shift->break_start) + self::minutes($shift->break_end), 2) : 0;
        $lunchOut = count($mid) >= 2 ? $mid[0] : (isset($mid[0]) && $mid[0] < $center ? $mid[0] : null);
        $lunchIn = count($mid) >= 2 ? end($mid) : (isset($mid[0]) && $mid[0] >= $center ? $mid[0] : null);

        return [
            'in' => self::clock($in),
            'out' => self::clock($out),
            'lunch_out' => self::clock($lunchOut),
            'lunch_in' => self::clock($lunchIn),
            'in_missing' => $in === null,
            'out_missing' => $out === null && ! $partial,
            'lunch_missing' => $hasLunch && ! $partial && $in !== null && $in < $lunchFrom && $out !== null && count($mid) < 2,
        ];
    }

    /** OT ตามสแกนของวันทำงาน + สถานะใบขอ; นาทีที่อนุมัติ = ช่วงที่ขอ ∩ (เข้า..ออก) เหมือน AttendanceProcessor */
    private function overtime(array $scans, ?Shift $shift, bool $workday, ?Collection $requests, bool $partial, int $minimum): array
    {
        $approved = $requests?->where('status', 'approved') ?? collect();
        $result = ['ot' => 0, 'ot_until' => null, 'ot_approved' => 0, 'ot_state' => match (true) {
            $approved->isNotEmpty() => 'approved',
            $requests?->isNotEmpty() ?? false => 'pending',
            default => null,
        }];
        if (count($scans) >= 2) {
            $result['ot_approved'] = (int) $approved->sum(fn (OtRequest $ot) => max(0, min(end($scans), self::minutes($ot->end_time)) - max($scans[0], self::minutes($ot->start_time))));
        }
        if ($workday && $shift && ! $partial && $scans !== []) {
            $extra = end($scans) - self::minutes($shift->end_time);
            if ($extra >= max(1, $minimum)) {
                $result['ot'] = $extra;
                $result['ot_until'] = self::clock(end($scans));
                $result['ot_state'] ??= 'missing';
            }
        }

        return $result;
    }

    /** @return array<string, array<int, int>> "pin|Y-m-d" → นาทีของวัน เรียงเวลา ตัดนาทีซ้ำ */
    private function punches(Collection $employees, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $grouped = [];
        AttendancePunch::query()->toBase()->select(['pin', 'punched_at'])
            ->whereIn('pin', $employees->pluck('scan_pin')->unique()->values())
            ->whereBetween('punched_at', [$from->startOfDay()->toDateTimeString(), $to->addDay()->setTime(4, 0)->toDateTimeString()])
            ->orderBy('punched_at')->get()
            ->each(function (object $punch) use (&$grouped) {
                $minute = self::minutes(substr((string) $punch->punched_at, 11, 5));
                $date = substr((string) $punch->punched_at, 0, 10);
                if ($minute < self::NIGHT_UNTIL) {
                    $date = CarbonImmutable::parse($date)->subDay()->toDateString();
                    $minute += 24 * 60;
                }
                $grouped["{$punch->pin}|{$date}"][$minute] = $minute;
            });

        return array_map(array_values(...), $grouped);
    }

    /** @return array<string, int> วัน → นาทีของสแกนสุดท้ายทั้งบริษัท (ไม่มีคีย์ = วันนั้นไม่มีสแกนเลย) */
    private function companyDays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return AttendancePunch::query()->toBase()->selectRaw('date(punched_at) as d, max(punched_at) as m')
            ->whereBetween('punched_at', [$from->startOfDay()->toDateTimeString(), $to->endOfDay()->toDateTimeString()])
            ->groupByRaw('date(punched_at)')->get()
            ->mapWithKeys(fn (object $row) => [(string) $row->d => self::minutes(substr((string) $row->m, 11, 5))])->all();
    }

    private static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    private static function clock(?int $minutes): ?string
    {
        return $minutes === null ? null : sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }
}
