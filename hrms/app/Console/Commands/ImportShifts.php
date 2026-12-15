<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Console\Command;

/**
 * ตั้งกะการทำงาน + กะรายคนจากไฟล์ JSON (ถอดจาก LegacyHR › ข้อมูลองค์กร › กะการทำงาน และ จัดการกะการทำงาน-วันหยุด)
 *   {"default": "WC001",
 *    "shifts": [{"code": "WC001", "name": "…", "start": "08:00", "end": "17:00", "break_start": "12:00", "break_end": "13:00", "requires_scan": true}],
 *    "assignments": {"WC002": ["68015", "68016"]}}
 * พนักงานที่ไม่อยู่ใน assignments = ใช้กะเริ่มต้น (shift_id ว่าง) — รันซ้ำได้ ใช้ --dry-run ดูก่อน
 * วันทำงานประจำสัปดาห์ของกะที่มีอยู่แล้วไม่ถูกแก้ (HR ตั้งเองในหน้ากะการทำงาน)
 */
class ImportShifts extends Command
{
    protected $signature = 'hr:import-shifts {file} {--dry-run}';

    protected $description = 'ตั้งกะการทำงานและกะรายคนจากไฟล์ที่ถอดจาก LegacyHR';

    public function handle(): int
    {
        $data = json_decode((string) @file_get_contents($this->argument('file')), true);
        if (! is_array($data) || empty($data['shifts']) || empty($data['default'])) {
            $this->error('ไฟล์อ่านไม่ได้ หรือไม่มี shifts / default');

            return self::FAILURE;
        }
        $dry = (bool) $this->option('dry-run');
        $changes = 0;

        // กะเริ่มต้นเดิมที่สร้างจากระเบียบบริษัท (NORMAL) = กะเริ่มต้นของ LegacyHR → เปลี่ยนรหัสให้ตรงกันแทนการสร้างซ้ำ
        $legacy = Shift::where('code', 'NORMAL')->first();
        if ($legacy && ! Shift::where('code', $data['default'])->exists()) {
            $this->line("เปลี่ยนรหัสกะ NORMAL → {$data['default']}");
            $changes++;
            $dry || $legacy->update(['code' => $data['default']]);
        }

        $ids = [];
        foreach ($data['shifts'] as $row) {
            $attributes = [
                'name' => $row['name'], 'start_time' => $row['start'], 'end_time' => $row['end'],
                'break_start' => $row['break_start'] ?? null, 'break_end' => $row['break_end'] ?? null,
                'requires_scan' => $row['requires_scan'] ?? true, 'is_default' => $row['code'] === $data['default'], 'is_active' => true,
            ];
            $shift = Shift::where('code', $row['code'])->first() ?? ($dry && $legacy && $row['code'] === $data['default'] ? $legacy : null);
            if (! $shift) {
                $this->line("เพิ่มกะ {$row['code']} {$row['name']}");
                $changes++;
                $shift = $dry ? null : Shift::create(['code' => $row['code'], 'work_days' => [1, 2, 3, 4, 5, 6], 'late_grace_minutes' => 0] + $attributes);
            } else {
                $shift->fill($attributes);
                // เวลาใน DB เป็น HH:MM:SS — เทียบเฉพาะ HH:MM
                $dirty = collect($shift->getDirty())->reject(fn ($value, $key) => str_ends_with($key, '_time') || str_starts_with($key, 'break_')
                    ? substr((string) $shift->getOriginal($key), 0, 5) === substr((string) $value, 0, 5) : false);
                if ($dirty->isNotEmpty()) {
                    $this->line("แก้กะ {$row['code']}: ".$dirty->keys()->implode(', '));
                    $changes++;
                    $dry ? $shift->syncOriginal() : $shift->save();
                } else {
                    $shift->syncOriginal();
                }
            }
            $ids[$row['code']] = $shift?->id;
        }

        // กะรายคน: คนที่ระบุ → กะนั้น, คนที่เหลือ → กะเริ่มต้น (shift_id ว่าง)
        $wanted = [];
        foreach ($data['assignments'] ?? [] as $code => $employeeCodes) {
            foreach ($employeeCodes as $employeeCode) {
                $wanted[(string) $employeeCode] = $code;
            }
        }
        $names = Shift::pluck('code', 'id');
        foreach (Employee::orderBy('employee_code')->get() as $employee) {
            $target = $wanted[$employee->employee_code] ?? null;
            unset($wanted[$employee->employee_code]);
            $current = $employee->shift_id ? ($names[$employee->shift_id] ?? '?') : null;
            if ($current === $target) {
                continue;
            }
            $this->line("{$employee->employee_code} {$employee->full_name}: ".($current ?? 'กะเริ่มต้น').' → '.($target ?? 'กะเริ่มต้น'));
            $changes++;
            $dry || $employee->update(['shift_id' => $target ? $ids[$target] : null]);
        }
        if ($wanted) {
            $this->warn('ไม่พบพนักงานในระบบ: '.implode(', ', array_keys($wanted)));
        }

        $this->info(($dry ? '[dry-run] จะเปลี่ยน ' : 'เปลี่ยนแล้ว ')."{$changes} รายการ");

        return self::SUCCESS;
    }
}
