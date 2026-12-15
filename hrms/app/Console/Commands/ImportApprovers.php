<?php

namespace App\Console\Commands;

use App\Models\Employee;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * กรอกสายอนุมัติจากไฟล์ที่ HR ตรวจแล้ว "สายอนุมัติพนักงาน-ให้HRยืนยัน-2026-12-04.xlsx" แผ่น "สายอนุมัติ"
 *   A รหัส · E ผู้อนุมัติลำดับ 1 → manager_id · F ลำดับ 2 ลากิจ/พักร้อน (กรรมการกำกับสายงาน) → director_id
 *   G หัวหน้างานอนุมัติ OT (ระบบใช้ลำดับ 1 — แจ้งเตือนถ้าต่าง) · H HR ตรวจแล้ว (ว่าง = ข้าม เว้นแต่ --all)
 * ช่องผู้อนุมัติเขียน "รหัส ชื่อ" ใช้แค่รหัสตัวหน้า — รันซ้ำได้ ใช้ --dry-run ดูก่อน
 */
class ImportApprovers extends Command
{
    protected $signature = 'hr:import-approvers {file} {--all : นำเข้าแถวที่ HR ยังไม่ติ๊กตรวจด้วย} {--dry-run}';

    protected $description = 'กรอกผู้บังคับบัญชาและกรรมการกำกับสายงานจากไฟล์สายอนุมัติที่ HR ตรวจแล้ว';

    public function handle(): int
    {
        $sheet = IOFactory::load($this->argument('file'))->getSheetByName('สายอนุมัติ');
        if (! $sheet) {
            $this->error('ไม่พบแผ่น สายอนุมัติ');

            return self::FAILURE;
        }
        $code = fn ($cell) => preg_match('/^\s*(\d+)/', (string) $cell, $m) ? $m[1] : null;
        $employees = Employee::withTrashed()->get()->keyBy('employee_code');
        $dry = (bool) $this->option('dry-run');
        [$changed, $unchecked, $problems] = [0, [], []];

        foreach (array_slice($sheet->toArray(null, true, false), 1) as $row) {
            $employee = $employees->get($code($row[0] ?? null));
            if (! $employee) {
                filled($row[0] ?? null) && $problems[] = "ไม่พบพนักงาน {$row[0]}";

                continue;
            }
            if (blank($row[7] ?? null) && ! $this->option('all')) {
                $unchecked[] = $employee->employee_code;

                continue;
            }
            $ids = [];
            foreach (['manager_id' => 4, 'director_id' => 5] as $field => $col) {
                $approver = $code($row[$col] ?? null);
                $ids[$field] = $approver ? $employees->get($approver)?->id : null;
                if ($approver && ! $ids[$field]) {
                    $problems[] = "{$employee->employee_code}: ไม่พบผู้อนุมัติ {$row[$col]}";
                }
                if ($ids[$field] === $employee->id) {
                    $problems[] = "{$employee->employee_code}: อนุมัติเอกสารของตัวเองไม่ได้ (".($field === 'manager_id' ? 'ลำดับ 1' : 'ลำดับ 2').') — ไม่กรอกช่องนี้';
                    $ids[$field] = null;
                }
            }
            if (($ot = $code($row[6] ?? null)) && $ot !== $code($row[4] ?? null)) {
                $problems[] = "{$employee->employee_code}: ผู้อนุมัติ OT ({$row[6]}) ต่างจากลำดับ 1 — ระบบยังใช้ลำดับ 1 อนุมัติ OT";
            }
            $employee->fill($ids);
            if ($employee->isDirty()) {
                $changed++;
                $this->line("{$employee->employee_code} {$employee->full_name}: ลำดับ 1 = ".($row[4] ?? '-').' · ลำดับ 2 = '.($row[5] ?? '-'));
                $dry || $employee->save();
            }
        }

        foreach ($problems as $problem) {
            $this->warn($problem);
        }
        if ($unchecked) {
            $this->warn('HR ยังไม่ติ๊กตรวจ (ข้าม) '.count($unchecked).' คน: '.implode(', ', $unchecked));
        }
        $this->info(($dry ? '[dry-run] จะแก้ ' : 'แก้แล้ว ')."{$changed} คน");

        return self::SUCCESS;
    }
}
