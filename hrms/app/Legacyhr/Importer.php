<?php

namespace App\Legacyhr;

use App\Console\Commands\ImportHmsEmployees;
use App\Models\AttendanceCycleSummary;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveOpeningBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\Shift;
use App\Services\AttendanceProcessor;
use App\Services\WorkSchedule;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * เขียนข้อมูลที่ดึงจาก LegacyHR ลงตารางปกติของระบบ (ติดป้าย source = legacyhr) — รันซ้ำได้ ผลเหมือนเดิม
 * ทุกส่วนมี guard: ข้อมูลน้อยผิดปกติ = หยุด ไม่ทับของเดิม
 */
class Importer
{
    private const MIN_PEOPLE = 20;

    /** ชื่อประเภทลาใน LegacyHR (ขึ้นต้นด้วย) → รหัสประเภทลา — เรียงจากชื่อยาวไปสั้น */
    private const LEAVE_TYPES = [
        'ลากิจฉุกเฉินไม่ได้รับค่าจ้าง' => '12',
        'ลาป่วยไม่มีใบรับรองแพทย์' => '11',
        'ลาป่วยไม่ได้รับค่าจ้าง' => '07',
        'ลาป่วยมีใบรับรองแพทย์' => '03',
        'ลากิจไม่ได้รับค่าจ้าง' => '02',
        'ลากิจได้รับค่าจ้าง' => '01',
        'ลากิจฉุกเฉิน' => '10',
        'ลาพักร้อน' => '06',
    ];

    private array $counts = [];

    private array $notes = [];

    private bool $dry = false;

    public function __construct(private WorkSchedule $schedule, private AttendanceProcessor $processor, private HrRules $rules) {}

    /** @return array{counts: array<string, int|float>, notes: array<int, string>} */
    public function run(string $part, array $data, ?string $from, ?string $to, bool $dry = false): array
    {
        $this->counts = $this->notes = [];
        $this->dry = $dry;
        DB::transaction(function () use ($part, $data, $from, $to, $dry) {
            match ($part) {
                'employees' => $this->employees($data),
                'holidays' => $this->holidays($data, $from, $to),
                'schedule' => $this->workSchedule($data),
                'scans' => $this->scans($data),
                'leaves' => $this->leaves($data, $from, $to),
                'cycle' => $this->cycle($data, $from, $to),
                'finish' => $this->finish($from, $to),
            };
            if ($dry) {
                DB::rollBack();
                DB::beginTransaction(); // ให้ transaction() ปิดของเปล่าได้ตามปกติ
            }
        });
        $this->schedule->forget();

        return ['counts' => $this->counts, 'notes' => $this->notes];
    }

    // ---------- พนักงาน: {code, name, nickname, dept, type, position, active} ----------
    private function employees(array $rows): void
    {
        if (count(array_filter($rows, fn ($r) => $r['active'])) < self::MIN_PEOPLE) {
            throw new GuardException('ได้รายชื่อพนักงานน้อยผิดปกติ ('.count($rows).' คน) — ไม่นำเข้า');
        }
        $this->counts = ['received' => count($rows), 'created' => 0, 'moved' => 0, 'resigned' => 0];
        $known = Employee::withTrashed()->whereIn('employee_code', array_column($rows, 'code'))->get()->keyBy('employee_code');

        foreach ($rows as $row) {
            $employee = $known->get($row['code']);
            if (! $employee) {
                if ($row['active']) {
                    $this->createEmployee($row);
                }

                continue;
            }
            if ($employee->trashed()) {
                continue;
            }
            // ลาออก: LegacyHR ระบุเองเท่านั้น (ไม่เดาจากการหายไปจากรายชื่อ)
            // LegacyHR ไม่ส่งวันพ้นสภาพมา → ใส่วันที่ดึงไว้ก่อน ไม่งั้นงวดเงินเดือนสุดท้ายจะไม่มีชื่อ (PayrollService กรองด้วย end_date) — HR แก้ให้ตรงได้
            if (! $row['active'] && $employee->status !== 'resigned') {
                $employee->update(['status' => 'resigned', 'end_date' => $employee->end_date ?? today()]);
                $this->counts['resigned']++;
                $this->notes[] = "{$row['code']} พ้นสภาพตาม LegacyHR — ตรวจวันพ้นสภาพ (ใส่วันที่ดึงไว้ก่อน)";
            }
            $department = $row['active'] ? $this->department($row['dept'] ?? null) : null;
            if ($department && $department->id !== $employee->department_id) {
                $employee->moveTo($department, ['source' => 'legacyhr']);
                $this->counts['moved']++;
                $this->notes[] = "{$row['code']} ย้ายไป {$department->code}";
            }
        }
    }

    private function createEmployee(array $row): void
    {
        [$prefix, $first, $last] = ImportHmsEmployees::splitName($row['name']);
        $department = $this->department($row['dept'] ?? null);
        $position = trim((string) ($row['position'] ?? ''));
        Employee::create([
            'employee_code' => $row['code'],
            'scan_pin' => ctype_digit($row['code']) && ! Employee::where('scan_pin', $row['code'])->exists() ? $row['code'] : null,
            'prefix' => $prefix, 'first_name' => $first, 'last_name' => $last, 'nickname' => $row['nickname'] ?: null,
            'department_id' => $department?->id, 'site_id' => $department?->site_id,
            'position_id' => $position !== '' && $position !== '-' ? Position::firstOrCreate(['name' => $position])->id : null,
            'employment_type' => ImportHmsEmployees::employmentType((string) ($row['type'] ?? '')),
            'status' => 'probation',
        ]);
        $this->counts['created']++;
        $this->notes[] = "{$row['code']} พนักงานใหม่ — HR เติมวันเริ่มงาน/ผู้บังคับบัญชา";
    }

    private function department(?string $value): ?Department
    {
        if (! preg_match('/^\s*(D\d+)\s*:?\s*(.*)$/u', (string) $value, $m)) {
            return null;
        }

        // หน่วยงานใหม่: สร้างชื่อไว้ก่อน ให้ HR ผูกไซต์เอง
        return Department::where('code', $m[1])->first()
            ?? tap(Department::create(['code' => $m[1], 'name' => trim($m[2]) ?: $m[1], 'type' => str_contains($m[2], 'โครงการ') ? 'project' : 'office']),
                fn () => $this->notes[] = "หน่วยงานใหม่ {$m[1]} — HR ผูกไซต์งาน");
    }

    // ---------- วันหยุดบริษัท: {date, name} ของปี from–to ----------
    private function holidays(array $rows, ?string $from, ?string $to): void
    {
        $this->counts = ['received' => count($rows), 'created' => 0];
        $existing = Holiday::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get()->keyBy(fn (Holiday $h) => $h->date->toDateString());
        foreach ($rows as $row) {
            if (! $existing->has($row['date'])) {
                Holiday::create(['date' => $row['date'], 'name' => $row['name'], 'type' => 'public']);
                $this->counts['created']++;
            }
        }
        $gone = $existing->keys()->diff(array_column($rows, 'date'));
        if ($rows && $gone->isNotEmpty()) {
            $this->notes[] = 'อยู่ในระบบแต่ไม่มีใน LegacyHR (ไม่ลบให้): '.$gone->implode(', ');
        }
    }

    // ---------- วันทำงาน/วันหยุดรายคน: {code, days: {Y-m-d: "00|01|03[:กะ]"}} ----------
    private function workSchedule(array $rows): void
    {
        if (count($rows) < self::MIN_PEOPLE) {
            throw new GuardException('ตารางวันทำงานมีน้อยผิดปกติ ('.count($rows).' คน) — ไม่นำเข้า');
        }
        $ids = Employee::withTrashed()->whereIn('employee_code', array_column($rows, 'code'))->pluck('id', 'employee_code');
        $batch = [];
        $unknown = [];
        foreach ($rows as $row) {
            if (! isset($ids[$row['code']])) {
                $unknown[] = $row['code'];

                continue;
            }
            foreach ($row['days'] as $date => $value) {
                [$flag, $shift] = array_pad(explode(':', (string) $value, 2), 2, null);
                $kind = match ($flag) {
                    '00' => 'work',
                    '01' => 'holiday',
                    '02', '03' => 'off',
                    default => null,
                };
                if ($kind && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    $batch[] = ['employee_id' => $ids[$row['code']], 'date' => $date, 'kind' => $kind, 'shift_code' => $shift ?: null, 'source' => 'legacyhr'];
                }
            }
        }
        $dates = array_unique(array_column($batch, 'date'));
        // ตารางที่ HR ตั้งเองในระบบนี้ (source ว่าง) ไม่ถูกทับ
        $manual = DB::table('work_schedule_days')->whereNull('source')->whereIn('employee_id', $ids->values())->get(['employee_id', 'date'])
            ->mapWithKeys(fn ($r) => [$r->employee_id.'|'.substr((string) $r->date, 0, 10) => true]);
        $batch = array_values(array_filter($batch, fn ($r) => ! $manual->has($r['employee_id'].'|'.$r['date'])));
        foreach (array_chunk($batch, 500) as $chunk) {
            DB::table('work_schedule_days')->upsert($chunk, ['employee_id', 'date'], ['kind', 'shift_code', 'source']);
        }
        $this->counts = ['people' => count($rows) - count($unknown), 'days' => count($batch), 'dates' => count($dates), 'off' => count(array_filter($batch, fn ($r) => $r['kind'] === 'off'))];
        if ($unknown) {
            $this->notes[] = 'ไม่พบรหัสในระบบ: '.implode(', ', $unknown);
        }
    }

    // ---------- การสแกน: {pin, at, device, lat, lng} ----------
    private function scans(array $rows): void
    {
        $now = now();
        $batch = array_map(fn (array $row) => [
            'source' => 'legacyhr',
            // ชื่อเครื่องแบบเดียวกับ hr:import-hs-scans → สแกนที่นำเข้าแล้วไม่ซ้ำ
            'device_sn' => mb_substr('HS-'.($row['device'] ?: 'unknown'), 0, 50),
            'pin' => mb_substr((string) $row['pin'], 0, 24),
            'punched_at' => CarbonImmutable::parse($row['at'])->format('Y-m-d H:i:s'),
            'latitude' => $row['lat'] ?? null,
            'longitude' => $row['lng'] ?? null,
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows);
        $inserted = 0;
        foreach (array_chunk($batch, 500) as $chunk) {
            $inserted += DB::table('attendance_punches')->insertOrIgnore($chunk);
        }
        $this->counts = ['received' => count($rows), 'inserted' => $inserted];
        $unknown = array_diff(array_unique(array_column($batch, 'pin')), Employee::withTrashed()->whereNotNull('scan_pin')->pluck('scan_pin')->all());
        if ($unknown) {
            $this->notes[] = 'รหัสสแกนที่ไม่ตรงกับพนักงานในระบบ: '.implode(', ', $unknown);
        }
    }

    /**
     * ใบลาทั้งปี (ต้องครบทุกคน):
     *  days = วันลาที่ใช้จริงรายวัน จากรายงานรายละเอียดโควตา {code, date, type, days, note} — แหล่งจริงของใบที่อนุมัติแล้ว
     *         (LegacyHR มีวันลาที่ HR ใส่ตรงโดยไม่มีเอกสาร และวันที่ใช้จริงอาจน้อยกว่าที่ขอ)
     *  docs = เอกสารลา {doc, code, type, start, end, start_time, end_time, status, note} — ใช้เฉพาะใบรออนุมัติ/ไม่อนุมัติ,
     *         ใบอนุมัติของวันข้างหน้าที่รายงานยังไม่ลง และบอกว่าครึ่งวันนั้นเช้าหรือบ่าย
     */
    private function leaves(array $data, ?string $from, ?string $to): void
    {
        $days = array_filter($data['days'] ?? [], fn (array $d) => (float) $d['days'] > 0 && ! str_starts_with($d['type'], 'ขาดงาน'));
        $docs = $data['docs'] ?? [];
        $existing = LeaveRequest::where('source', 'legacyhr')->whereDate('start_date', '>=', $from)->whereDate('start_date', '<=', $to)->get();
        $had = (float) $existing->where('status', 'approved')->sum('days');
        $now = array_sum(array_column($days, 'days'));
        if ($now < $had * 0.8) {
            throw new GuardException('ได้วันลาแค่ '.round($now, 2).' วัน (เดิม '.round($had, 2).') — ไม่นำเข้า');
        }

        $types = LeaveType::pluck('id', 'code');
        $employees = Employee::withTrashed()->with('shift')->whereIn('employee_code', [...array_column($days, 'code'), ...array_column($docs, 'code')])->get()->keyBy('employee_code');
        $this->schedule->preload($employees->pluck('id'), CarbonImmutable::parse($from), CarbonImmutable::parse($to)->addMonths(2));
        $holidays = Holiday::whereDate('date', '>=', $from)->get()->mapWithKeys(fn (Holiday $h) => [$h->date->toDateString() => true]);
        // คนที่ยังใช้ยอด "ใช้ไป" ที่ยกมา (ไม่มีประวัติรายใบ) — นำเข้าใบลาจะนับซ้ำ
        $opening = LeaveOpeningBalance::where('year', (int) substr((string) $from, 0, 4))->where('used', '>', 0)->pluck('employee_id')->flip();
        $skipped = [];
        $usable = function (array $row) use ($employees, $types, $opening, &$skipped): ?array {
            $employee = $employees->get($row['code']);
            $typeCode = $this->leaveTypeCode($row['type']);
            $reason = match (true) {
                ! $employee => 'ไม่พบพนักงาน',
                ! $typeCode || ! isset($types[$typeCode]) => "ประเภท {$row['type']}",
                $opening->has($employee->id) => 'ใช้ยอดยกมา',
                default => null,
            };
            if ($reason) {
                $skipped["{$row['code']} ({$reason})"] = true;

                return null;
            }

            return [$employee, $typeCode];
        };

        // ช่วงเวลาที่ขอลาของแต่ละวัน: code|date → [from, to] (ใบวันเดียว)
        $times = collect($docs)->filter(fn ($d) => $d['start'] === $d['end'] && $d['start_time'])->keyBy(fn ($d) => "{$d['code']}|{$d['start']}");
        $wanted = []; // ref → ค่าของใบ

        // 1) วันลาที่ใช้จริง: วันเต็มติดกัน ประเภท+หมายเหตุเดียวกัน รวมเป็นใบเดียว
        $covered = [];
        foreach (collect($days)->sortBy(fn ($d) => "{$d['code']}|{$d['date']}|{$d['type']}")->groupBy('code') as $code => $items) {
            $last = null;
            foreach ($items as $d) {
                $covered["{$code}|{$d['date']}"] = true;
                if (! $ok = $usable($d)) {
                    continue;
                }
                [$employee, $typeCode] = $ok;
                $full = abs((float) $d['days'] - 1.0) < 0.0005;
                if ($full && $last !== null && $wanted[$last]['day_part'] === 'full' && $wanted[$last]['_type'] === $typeCode && $wanted[$last]['reason'] === ($d['note'] ?: null)
                    && CarbonImmutable::parse($wanted[$last]['end_date'])->addDay()->toDateString() === $d['date']) {
                    $wanted[$last]['end_date'] = $d['date'];
                    $wanted[$last]['days'] += 1.0;

                    continue;
                }
                $base = "{$employee->id}|{$d['date']}|{$typeCode}";
                for ($n = 0, $ref = $base; isset($wanted[$ref]); $ref = "{$base}|".++$n);
                $wanted[$ref] = [
                    'employee_id' => $employee->id, 'leave_type_id' => $types[$typeCode], '_type' => $typeCode, 'status' => 'approved',
                    'start_date' => $d['date'], 'end_date' => $d['date'], 'days' => round((float) $d['days'], 3), 'reason' => $d['note'] ?: null,
                    'day_part' => $full ? 'full' : (abs((float) $d['days'] - 0.5) < 0.0005 ? $this->halfOf($times->get("{$code}|{$d['date']}"), $this->processor->shiftFor($employee)) : 'hour'),
                ];
                $last = $ref;
            }
        }

        // 2) เอกสาร: รออนุมัติ / ไม่อนุมัติ และอนุมัติแล้วของวันข้างหน้าที่ยังไม่อยู่ในรายงาน
        $today = CarbonImmutable::today()->toDateString();
        $pending = 0;
        foreach ($docs as $doc) {
            $status = ['01' => 'pending', '02' => 'approved', '03' => 'rejected'][$doc['status']] ?? null;
            if (! $status || ($status === 'approved' && ($doc['start'] <= $today || isset($covered["{$doc['code']}|{$doc['start']}"])))) {
                continue;
            }
            if (! $ok = $usable($doc)) {
                continue;
            }
            $pending += $status === 'pending' ? 1 : 0;
            foreach ($this->segments($ok[0], $doc, $holidays) as $i => $segment) {
                $wanted['doc:'.$doc['doc'].($i ? "#{$i}" : '')] = [...$segment, 'employee_id' => $ok[0]->id, 'leave_type_id' => $types[$ok[1]], 'status' => $status, 'reason' => $doc['note'] ?: null];
            }
        }

        // 3) เขียน: จับคู่ด้วย ref; ประวัติที่นำเข้าก่อนมี ref จับคู่ด้วย คน+วันเริ่ม+ประเภท
        $this->counts = ['leave_days' => round($now, 3), 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0, 'pending' => $pending];
        $byRef = $existing->whereNotNull('source_ref')->keyBy('source_ref');
        $typeCodes = $types->flip();
        $legacy = $existing->whereNull('source_ref')->keyBy(fn (LeaveRequest $l) => "{$l->employee_id}|{$l->start_date->toDateString()}|{$typeCodes[$l->leave_type_id]}");
        $kept = [];
        foreach ($wanted as $ref => $values) {
            unset($values['_type']);
            $model = $byRef->get($ref) ?? $legacy->get($ref) ?? new LeaveRequest;
            $model->forceFill($values + ['source' => 'legacyhr', 'source_ref' => $ref]);
            if ($values['status'] !== 'pending' && ! $model->decided_at) {
                $model->forceFill(['decided_at' => now(), 'decision_note' => 'จาก LegacyHR']);
            }
            $touched = array_diff(array_keys($model->getDirty()), ['source_ref', 'decided_at', 'decision_note']);
            $this->counts[! $model->exists ? 'created' : ($touched ? 'updated' : 'unchanged')]++;
            $model->isDirty() && $model->saveQuietly();
            $kept[$model->id] = true;
        }

        // 4) ที่ไม่อยู่ใน LegacyHR แล้ว (ยกเลิก/แก้วัน) = ลบออก สำรองไว้ก่อน; คนที่ถูกข้ามไม่แตะ
        $gone = $existing->filter(fn (LeaveRequest $l) => ! isset($kept[$l->id]) && ! $opening->has($l->employee_id));
        if ($gone->isNotEmpty()) {
            $this->dry || Storage::disk('local')->put('legacyhr-leaves-removed-'.now()->format('Ymd-His').'.json', $gone->values()->toJson(JSON_UNESCAPED_UNICODE));
            LeaveRequest::whereIn('id', $gone->pluck('id'))->delete();
            $this->counts['removed'] = $gone->count();
        }
        if ($skipped) {
            $this->notes[] = 'ข้ามใบลาของ: '.implode(', ', array_keys($skipped));
        }
    }

    /** ครึ่งวันเช้าหรือบ่าย จากเวลาที่ขอ (ไม่มีเอกสาร = เช้า) */
    private function halfOf(?array $doc, ?Shift $shift): string
    {
        return $doc && substr((string) $doc['start_time'], 0, 5) >= substr((string) ($shift?->break_start ?? '12:00'), 0, 5) ? 'pm' : 'am';
    }

    private function leaveTypeCode(string $name): ?string
    {
        foreach (self::LEAVE_TYPES as $prefix => $code) {
            if (str_starts_with($name, $prefix)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * ใบลา 1 ใบ → ช่วงวันลา: วันเต็มที่ต่อเนื่อง (ข้ามวันหยุด) รวมเป็นช่วงเดียว วันไม่เต็มแยกเป็นช่วงของตัวเอง
     *
     * @return array<int, array{start_date: string, end_date: string, day_part: string, days: float}>
     */
    private function segments(Employee $employee, array $row, Collection $holidays): array
    {
        $shift = $this->processor->shiftFor($employee);
        $start = CarbonImmutable::parse($row['start']);
        $end = CarbonImmutable::parse($row['end']);
        $out = [];
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            // ข้ามวันหยุดของคนนั้น (ใบวันเดียวแสดงเสมอ ให้เห็นว่ามีคำขอ)
            if (! $start->isSameDay($end) && $this->schedule->kind($employee, $date, $shift, $holidays->has($date->toDateString())) !== 'work') {
                continue;
            }
            [$part, $days] = $this->fraction($shift, $date->isSameDay($start) ? $row['start_time'] ?? null : null, $date->isSameDay($end) ? $row['end_time'] ?? null : null);
            $last = array_key_last($out);
            if ($part === 'full' && $last !== null && $out[$last]['day_part'] === 'full') {
                $out[$last]['end_date'] = $date->toDateString();
                $out[$last]['days'] += 1.0;
            } else {
                $out[] = ['start_date' => $date->toDateString(), 'end_date' => $date->toDateString(), 'day_part' => $part, 'days' => $days];
            }
        }

        return $out;
    }

    /** @return array{0: string, 1: float} ส่วนของวัน จากเวลาลา ∩ เวลากะ หักพักเที่ยง */
    private function fraction(?Shift $shift, ?string $from, ?string $to): array
    {
        $m = fn (?string $t, int $default) => $t ? (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2) : $default;
        $start = $m($shift?->start_time, 480);
        $end = $m($shift?->end_time, 1020);
        $a = max($start, $m($from, $start));
        $b = min($end, $m($to, $end));
        $breakFrom = $m($shift?->break_start, 720);
        $breakTo = $m($shift?->break_end, 780);
        $minutes = max(0, $b - $a) - max(0, min($b, $breakTo) - max($a, $breakFrom));
        $day = ($end - $start) - ($breakTo - $breakFrom);
        // ขอเวลาไม่ตรงกะแต่ยาวเท่าวันทำงาน (เช่น 09:00–18:00 ของกะ 08:00–17:00) = เต็มวัน
        if ($minutes >= $day - 5 || $m($to, $end) - $m($from, $start) >= $end - $start - 5) {
            return ['full', 1.0];
        }
        $days = round($minutes / $day, 3);

        return abs($days - 0.5) < 0.005 ? [$a < $breakFrom ? 'am' : 'pm', 0.5] : ['hour', max(0.001, $days)];
    }

    // ---------- ยอดสาย/ขาดของรอบ: {code, work_days, present_days, late_count, late_minutes, absent_days} ----------
    private function cycle(array $rows, ?string $from, ?string $to): void
    {
        if (count($rows) < self::MIN_PEOPLE) {
            throw new GuardException('ผลคำนวณเวลามีน้อยผิดปกติ ('.count($rows).' คน) — ไม่นำเข้า');
        }
        [$year, $month] = $this->rules->cycleOf(CarbonImmutable::parse($from));
        [$cycleFrom, $cycleTo] = $this->rules->cycle($year, $month);
        if ($cycleFrom->toDateString() !== $from || $to > $cycleTo->toDateString()) {
            throw new GuardException("ช่วง {$from} – {$to} ไม่ตรงรอบตัดยอด");
        }
        $ids = Employee::withTrashed()->whereIn('employee_code', array_column($rows, 'code'))->pluck('id', 'employee_code');
        foreach ($rows as $row) {
            if (isset($ids[$row['code']])) {
                AttendanceCycleSummary::updateOrCreate(['employee_id' => $ids[$row['code']], 'year' => $year, 'month' => $month], [
                    ...collect($row)->only(['work_days', 'present_days', 'late_count', 'late_minutes', 'absent_days'])->all(),
                    'from_date' => $from, 'to_date' => $to, 'source' => 'legacyhr',
                ]);
            }
        }
        $this->counts = ['people' => count($rows), 'late_minutes' => (int) array_sum(array_column($rows, 'late_minutes')), 'absent_days' => round(array_sum(array_column($rows, 'absent_days')), 3)];
    }

    /** คำนวณ attendance_days ของช่วงที่เพิ่งดึง (ไม่เกิน 10 วันต่อครั้ง — ที่เหลือใช้ hr:process-attendance) */
    private function finish(?string $from, ?string $to): void
    {
        $end = CarbonImmutable::parse($to);
        $start = CarbonImmutable::parse($from)->max($end->subDays(9));
        $this->counts = ['days' => $this->processor->processRange($start, $end)];
    }
}
