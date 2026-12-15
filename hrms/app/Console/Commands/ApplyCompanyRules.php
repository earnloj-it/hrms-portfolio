<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\PayPeriod;
use App\Models\Shift;
use Illuminate\Console\Command;

/**
 * ตั้งค่าระบบให้ตรงกฎบริษัท — รันซ้ำได้ ใช้ --dry-run ดูรายการที่จะเปลี่ยนก่อน
 * ที่มา: ระเบียบ 1 มี.ค. 2568 · HR.008.01-2569 · HR.009.01-2569 · ขั้นตอน OT / การทำเงินเดือน
 * (ตัวเลขสาย/OT/โบนัส อยู่ที่ config/hr.php → แก้ได้ในหน้า "กฎบริษัท" ไม่ได้ตั้งจากคำสั่งนี้)
 *
 * สิ่งที่ทำ:
 *  1) กะเริ่มต้น 08:00–17:00 พัก 12:00–13:00 จ.–ส. (สร้างเฉพาะเมื่อยังไม่มีกะเริ่มต้น)
 *  2) ประเภทลา: ปรับเงื่อนไขตามระเบียบ + เพิ่ม ลาคลอด / ทำหมัน / ฝึกอบรม / ทหาร / ป่วยจากการทำงาน
 *  3) งวดเวลาที่ยังเปิดอยู่: จัดวันที่ให้ตรงรอบตัดยอด (26–25)
 *  4) --ot-groups: เดากลุ่มเพดาน OT จากชื่อตำแหน่ง (เฉพาะคนที่ยังเป็นกลุ่มทั่วไป) ให้ HR ตรวจต่อ
 */
class ApplyCompanyRules extends Command
{
    protected $signature = 'hr:apply-company-rules {--dry-run : แสดงสิ่งที่จะเปลี่ยนโดยไม่บันทึก} {--ot-groups : เดากลุ่มเพดาน OT จากตำแหน่ง}';

    protected $description = 'ตั้งกะ/ประเภทลา/งวดเวลาให้ตรงระเบียบบริษัท (รันซ้ำได้)';

    /** ตำแหน่งที่เข้ากลุ่มเพดาน OT 48,000 (Draft / วิศวกร / หัวหน้างาน) */
    public const SENIOR_POSITION_PATTERN = '/วิศวกร|engineer|draft|เขียนแบบ|เขียนเเบบ|หัวหน้า|foreman|โฟร์แมน|ผู้จัดการ|manager|\bPM\b|supervisor|สถาปนิก|architect/iu';

    private bool $dry = false;

    private int $changes = 0;

    public function handle(): int
    {
        $this->dry = (bool) $this->option('dry-run');
        $this->changes = 0;

        $this->applyShift();
        $this->applyLeaveTypes();
        $this->applyPeriods();
        if ($this->option('ot-groups')) {
            $this->applyOtGroups();
        }

        $this->newLine();
        $this->info(($this->dry ? '[dry-run] จะเปลี่ยน ' : 'เปลี่ยนแล้ว ')."{$this->changes} รายการ");

        return self::SUCCESS;
    }

    private function applyShift(): void
    {
        $this->line('<comment>กะการทำงาน</comment>');
        if ($shift = Shift::where('is_default', true)->first()) {
            $this->line("  คงเดิม: มีกะเริ่มต้นอยู่แล้ว ({$shift->name} ".substr($shift->start_time, 0, 5).'–'.substr($shift->end_time, 0, 5).')');

            return;
        }

        $this->change('  สร้างกะเริ่มต้น "กะปกติ" 08:00–17:00 พัก 12:00–13:00 จันทร์–เสาร์ (นับสายทันที อนุโลมรวม 30 นาที/รอบ)', fn () => Shift::updateOrCreate(['code' => 'NORMAL'], [
            'name' => 'กะปกติ 08:00–17:00', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start' => '12:00', 'break_end' => '13:00', 'work_days' => [1, 2, 3, 4, 5, 6],
            'late_grace_minutes' => 0, 'is_default' => true, 'is_active' => true,
        ]));
    }

    private function applyLeaveTypes(): void
    {
        $this->line('<comment>ประเภทการลา</comment>');
        $all = fn (float $days) => collect(array_keys(Employee::TYPES))
            ->map(fn ($type) => ['employment_type' => $type, 'min_months' => 0, 'days' => $days])->all();

        // ประเภทใหม่ (สร้างเฉพาะรหัสที่ยังไม่มี — ไม่ทับที่ HR แก้แล้ว)
        $new = [
            // พ.ร.บ.คุ้มครองแรงงาน (ฉบับที่ 9) พ.ศ. 2568 มีผล 7 ธ.ค. 2568: ลาคลอด 120 วัน นายจ้างจ่าย 60 วัน (ระเบียบบริษัทเดิมเขียน 90/45)
            '20' => ['name' => 'ลาคลอด', 'is_paid' => true, 'advance_days' => 15, 'quota_rules' => $all(120), 'paid_days_limit' => 60, 'count_calendar_days' => true],
            '21' => ['name' => 'ลาเพื่อทำหมัน', 'is_paid' => true, 'advance_days' => 6, 'requires_attachment' => true, 'unlimited_quota' => true],
            // ระเบียบ 5.8 ไม่ได้ระบุว่าจ่ายค่าจ้างหรือไม่ → สร้างแบบปิดไว้ก่อน รอ HR ยืนยัน
            '22' => ['name' => 'ลาเพื่อฝึกอบรม', 'is_paid' => false, 'is_active' => false],
            '23' => ['name' => 'ลารับราชการทหาร (เรียกระดมพล)', 'is_paid' => true, 'advance_days' => 10, 'requires_attachment' => true, 'quota_rules' => $all(60), 'paid_days_limit' => 60],
            // ระเบียบ 5.3.2: บริษัทจ่าย 3 วันแรก ที่เหลือประกันสังคม/กองทุนเงินทดแทน — ไม่นับเป็นสถิติประเมิน/โบนัส
            '24' => ['name' => 'ลาป่วยเนื่องจากการทำงาน', 'is_paid' => true, 'retro_days' => 7, 'requires_attachment' => true, 'unlimited_quota' => true, 'paid_days_limit' => 3],
        ];
        foreach ($new as $code => $attributes) {
            if (LeaveType::where('code', $code)->exists()) {
                continue;
            }
            $this->change("  เพิ่ม {$code} {$attributes['name']}".(($attributes['is_active'] ?? true) ? '' : ' (ปิดใช้งานไว้ก่อน รอ HR ยืนยัน)'),
                fn () => LeaveType::create(['code' => $code] + $attributes));
        }

        // ประเภทเดิม: ปรับเฉพาะช่องที่ระเบียบกำหนด
        $rules = [
            '01' => ['max_consecutive_days' => 2, 'block_adjacent_holiday' => true, 'paid_during_probation' => false, 'counts_for_bonus' => true], // 5.4.1
            '02' => ['use_after' => '01', 'counts_for_bonus' => true],                                                                              // 5.4.3
            '03' => ['counts_for_bonus' => true],                                                                                                   // 5.3.1
            '06' => ['max_consecutive_days' => 3, 'block_adjacent_holiday' => true],                                                                // 5.5.1
            '07' => ['counts_for_bonus' => true],
            '10' => ['paid_during_probation' => false, 'counts_for_bonus' => true],                                                                 // 5.4.2
            '11' => ['shares' => '03', 'max_consecutive_days' => 1, 'paid_during_probation' => false, 'counts_for_bonus' => true],                  // 5.3.1 + 5.3.4
            '12' => ['counts_for_bonus' => true],
        ];
        foreach ($rules as $code => $attributes) {
            $type = LeaveType::where('code', $code)->first();
            if (! $type) {
                $this->warn("  ไม่พบประเภทลา {$code} — ข้าม");

                continue;
            }
            foreach (['shares' => 'shares_quota_with_id', 'use_after' => 'use_after_type_id'] as $alias => $column) {
                if (isset($attributes[$alias])) {
                    $attributes[$column] = LeaveType::where('code', $attributes[$alias])->value('id');
                    unset($attributes[$alias]);
                }
            }

            $type->fill($attributes);
            if (! $type->isDirty()) {
                continue;
            }
            $diff = collect($type->getDirty())->map(fn ($value, $key) => $key.': '.json_encode($type->getOriginal($key)).' → '.json_encode($value))->implode(', ');
            $this->change("  {$code} {$type->name} — {$diff}", fn () => $type->save());
            $type->syncOriginal(); // dry-run: ไม่ค้าง dirty ไปรอบถัดไป
        }
    }

    private function applyPeriods(): void
    {
        $this->line('<comment>งวดเวลา</comment>');
        if ($this->dry) {
            $this->line('  (dry-run) งวดที่ยังเปิดอยู่จะถูกจัดวันที่ให้ตรงรอบตัดยอด — งวดที่ล็อกแล้วไม่แตะ');

            return;
        }
        $changed = PayPeriod::realignOpen();
        $this->changes += $changed;
        $this->line("  จัดวันที่งวดที่เปิดอยู่ให้ตรงรอบตัดยอด: {$changed} งวด");
    }

    private function applyOtGroups(): void
    {
        $this->line('<comment>กลุ่มเพดาน OT (เดาจากตำแหน่ง — ให้ HR ตรวจ)</comment>');
        Employee::with('position')->where('status', '!=', 'resigned')->where('ot_cap_group', 'general')->orderBy('employee_code')->get()
            ->filter(fn (Employee $employee) => $employee->position && preg_match(self::SENIOR_POSITION_PATTERN, $employee->position->name))
            ->each(fn (Employee $employee) => $this->change(
                "  {$employee->employee_code} {$employee->full_name} — {$employee->position->name} → กลุ่ม 48,000",
                fn () => $employee->update(['ot_cap_group' => 'senior']),
            ));
    }

    private function change(string $message, callable $apply): void
    {
        $this->line($message);
        $this->changes++;
        if (! $this->dry) {
            $apply();
        }
    }
}
