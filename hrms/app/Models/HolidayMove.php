<?php

namespace App\Models;

use App\Services\AttendanceProcessor;
use App\Services\WorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * ย้ายวันหยุดของคนกลุ่มหนึ่ง: มาทำงานวันหยุดเดิม (from_date) แล้วหยุดวันใหม่ (to_date) แทน
 * เขียนลง work_schedule_days (source ว่าง — เส้นดึง LegacyHR ไม่ทับ) ให้ทุกส่วนที่อ่านผ่าน WorkSchedule เห็นตรงกัน: ลงเวลา, นับวันลา, ตารางเวลา
 */
class HolidayMove extends Model
{
    protected $fillable = ['from_date', 'to_date', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date'];
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'holiday_move_employee')->withTrashed();
    }

    /** @param array<int, int> $employeeIds */
    public static function apply(string $from, string $to, array $employeeIds, ?string $note = null, ?int $userId = null): self
    {
        return DB::transaction(function () use ($from, $to, $employeeIds, $note, $userId) {
            $move = self::create(['from_date' => $from, 'to_date' => $to, 'note' => $note ?: null, 'created_by' => $userId]);
            $move->employees()->sync($employeeIds);
            // วันหยุดเดิมเป็นวันหยุดบริษัท → วันใหม่นับเป็นวันหยุดบริษัทของคนนั้น; เดิมเป็นวันหยุดประจำสัปดาห์ → วันใหม่เป็นวันหยุดประจำ
            $kind = Holiday::whereDate('date', $from)->exists() ? 'holiday' : 'off';
            $rows = [];
            foreach ($employeeIds as $id) {
                $rows[] = ['employee_id' => $id, 'date' => $from, 'kind' => 'work', 'shift_code' => null, 'source' => null];
                $rows[] = ['employee_id' => $id, 'date' => $to, 'kind' => $kind, 'shift_code' => null, 'source' => null];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('work_schedule_days')->upsert($chunk, ['employee_id', 'date'], ['kind', 'shift_code', 'source']);
            }
            $move->recalculate();

            return $move;
        });
    }

    /** ยกเลิกการย้าย: ลบตารางงานที่การย้ายนี้ตั้งไว้ กลับไปใช้วันทำงานตามกะ/วันหยุดบริษัท (หรือที่เส้นดึงจะเติมรอบถัดไป) */
    public function revert(): void
    {
        DB::transaction(function () {
            DB::table('work_schedule_days')->whereNull('source')
                ->whereIn('employee_id', $this->employees()->pluck('employees.id'))
                ->where(fn ($query) => $query->whereDate('date', $this->from_date)->orWhereDate('date', $this->to_date))
                ->delete();
            $this->recalculate();
            $this->delete();
        });
    }

    /** คำนวณสรุปเวลาของวันที่ผ่านมาแล้วใหม่ (วันที่ล็อกงวดแล้วไม่ถูกแตะ) */
    private function recalculate(): void
    {
        app(WorkSchedule::class)->forget();
        $processor = app(AttendanceProcessor::class);
        $today = CarbonImmutable::today();
        foreach ([$this->from_date, $this->to_date] as $date) {
            $date = CarbonImmutable::parse($date);
            if ($date->gt($today)) {
                continue;
            }
            foreach ($this->employees()->with('department')->get() as $employee) {
                $processor->processDay($employee, $date);
            }
        }
    }
}
