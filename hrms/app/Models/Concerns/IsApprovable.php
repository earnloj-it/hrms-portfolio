<?php

namespace App\Models\Concerns;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayPeriod;
use App\Models\User;
use App\Support\ApprovalNotices;
use App\Support\HrRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำขอที่ต้องอนุมัติ (ใบลา, OT, ปรับเวลา) ตามข้อกำหนด 3.4
 *   ลำดับ 1 = ผู้บังคับบัญชาในสายงาน (ทุกระดับเหนือขึ้นไป)
 *   ลำดับ 2 = ดู secondLevel(): ฝ่ายบุคคล หรือกรรมการที่กำกับสายงานของผู้ยื่น — OT ไม่มีลำดับ 2
 * HR ({module}.manage) บันทึกแทนลำดับ 1 ได้ และแทนกรรมการได้เฉพาะพนักงานที่ยังไม่ได้กำหนดกรรมการ
 * model ที่ใช้ต้องมี: employee_id, status, decided_by, decided_at, decision_note และ const PERMISSION_MODULE
 * (+ approved1_by, approved1_at ถ้ามีลำดับ 2)
 */
trait IsApprovable
{
    // consent = OT ฉุกเฉินที่หัวหน้างานสร้างให้ รอพนักงานยินยอมใน LINE (ข้อกำหนด 4.5) — ใช้กับ OT เท่านั้น
    public const STATUSES = ['pending' => 'รออนุมัติ', 'approved' => 'อนุมัติ', 'rejected' => 'ไม่อนุมัติ', 'cancelled' => 'ยกเลิก', 'consent' => 'รอพนักงานยินยอม'];

    public const STATUS_COLORS = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'gray', 'consent' => 'info'];

    /** แจ้งเตือน LINE ตามข้อกำหนด 7.2 / 8 — ครอบทั้งที่ยื่น/อนุมัติจากเว็บและจาก LINE */
    public static function bootIsApprovable(): void
    {
        static::created(fn (self $request) => ApprovalNotices::created($request));
        static::updated(fn (self $request) => ApprovalNotices::updated($request));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /** มาจาก LegacyHR และยังดึงอยู่ → ดูอย่างเดียว อนุมัติ/ยกเลิกที่ LegacyHR */
    public function isManagedElsewhere(): bool
    {
        return ($this->attributes['source'] ?? null) === 'legacyhr' && HrRules::value('legacyhr_sync');
    }

    /** ช่วงวันที่ของคำขอ [from, to] — ใช้เช็กงวดที่ล็อก */
    public function dateRange(): array
    {
        return isset($this->attributes['start_date']) ? [$this->start_date, $this->end_date] : [$this->work_date, $this->work_date];
    }

    public function inLockedPeriod(): bool
    {
        return PayPeriod::isRangeLocked(...$this->dateRange());
    }

    public function canBeDecidedBy(User $user): bool
    {
        if ($this->isManagedElsewhere() || $this->inLockedPeriod()) {
            return false;
        }
        if (! $this->isPending() || $user->employee_id === $this->employee_id) {
            return false; // อนุมัติคำขอของตัวเองไม่ได้ แม้เป็น HR
        }

        return $this->awaitsSecond() ? $this->isSecondApprover($user) : $this->isFirstApprover($user);
    }

    /** ลำดับ 2 ของคำขอนี้: null = ลำดับเดียว, 'hr' = ฝ่ายบุคคล, 'director' = กรรมการที่กำกับสายงานของผู้ยื่น */
    public function secondLevel(): ?string
    {
        return null;
    }

    /** ลำดับ 1 อนุมัติแล้ว กำลังรอลำดับ 2 */
    public function awaitsSecond(): bool
    {
        return $this->isPending() && $this->secondLevel() !== null && $this->approved1_at !== null;
    }

    private function isFirstApprover(User $user): bool
    {
        $module = static::PERMISSION_MODULE;

        return $user->can("{$module}.manage")
            || ($user->can("{$module}.approve") && $user->employee && $this->isFirstEmployee($user->employee));
    }

    /** พนักงานคนนี้อนุมัติลำดับ 1 ได้: ผู้บังคับบัญชาในสายงาน (OtRequest ของคนขับที่ฝ่ายจัดซื้อสั่งใช้ PM ไซต์แทน) */
    public function isFirstEmployee(Employee $approver): bool
    {
        return in_array($this->employee_id, $approver->subordinateIds(), true);
    }

    /** ใบที่รอพนักงานคนนี้อนุมัติลำดับ 1 — คู่กับ isFirstEmployee() */
    protected function firstStage(Builder $query, Employee $approver, array $team): Builder
    {
        return $query->whereIn('employee_id', $team);
    }

    /** กรรมการที่เป็นลำดับ 2 ของใบนี้ (id พนักงาน) — null = ลำดับ 2 เป็นหัวหน้าฝ่ายบุคคล */
    public function secondDirectorId(): ?int
    {
        // เอกสารของฝ่ายบุคคลเอง → กรรมการที่กำกับสายงานบุคคลเป็นลำดับ 2 · ยังไม่กำหนดกรรมการ → ฝ่ายบุคคลอนุมัติแทน
        $byDirector = $this->secondLevel() === 'director' || $this->employee?->user?->can(static::PERMISSION_MODULE.'.manage');

        return $byDirector ? $this->employee?->director_id : null;
    }

    public function isSecondApprover(User $user): bool
    {
        $module = static::PERMISSION_MODULE;
        $director = $this->secondDirectorId();

        return $director
            ? $user->employee_id === $director && $user->can("{$module}.approve")
            : $user->can("{$module}.manage") && $user->hasAnyRole(User::HR_HEAD_ROLES);
    }

    public function canBeCancelledBy(User $user): bool
    {
        if ($this->isManagedElsewhere() || $this->inLockedPeriod()) {
            return false;
        }
        $module = static::PERMISSION_MODULE;

        // เจ้าของยกเลิกได้ขณะรออนุมัติ; HR ยกเลิกได้แม้อนุมัติแล้ว (เช่น ลาแล้วไม่ได้หยุดจริง)
        return ($this->isPending() && $user->employee_id === $this->employee_id)
            || (in_array($this->status, ['pending', 'approved'], true) && $user->can("{$module}.manage"));
    }

    public function decide(User $user, bool $approve, ?string $note = null): void
    {
        // อนุมัติลำดับ 1 โดยคนที่ไม่ใช่ลำดับ 2 → บันทึกไว้แล้วรอลำดับ 2 (คนเดียวกันทั้งสองลำดับ = อนุมัติครั้งเดียว); ไม่อนุมัติลำดับใดก็จบ
        if ($approve && $this->secondLevel() !== null && $this->approved1_at === null) {
            $this->forceFill(['approved1_by' => $user->id, 'approved1_at' => now()]);
            if (! $this->isSecondApprover($user)) {
                $this->save();

                return;
            }
        }

        $this->forceFill([
            'status' => $approve ? 'approved' : 'rejected',
            'decided_by' => $user->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ])->save();
    }

    public function cancel(User $user, ?string $note = null): void
    {
        $this->forceFill([
            'status' => 'cancelled',
            'decided_by' => $user->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ])->save();
    }

    // ----- อนุมัติจาก LINE (LIFF): ผู้อนุมัติเป็นพนักงานที่ไม่มีบัญชีเว็บ จึงดูจากสายบังคับบัญชา/กรรมการโดยตรง -----
    // ลำดับ 2 ที่เป็น "ฝ่ายบุคคล": หัวหน้าฝ่ายบุคคลที่มีบัญชีเว็บผูกกับพนักงาน อนุมัติใน LINE ได้ด้วย (ข้อกำหนด 5.3 ข้อ 3)

    public function deciderEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'decided_by_employee_id')->withTrashed();
    }

    /** ชื่อผู้ตัดสิน ไม่ว่าจะทำจากเว็บหรือจาก LINE */
    public function getDecidedByNameAttribute(): ?string
    {
        return $this->decider?->name ?? $this->deciderEmployee?->full_name;
    }

    /** พนักงานคนนี้เป็นลำดับ 2 ของใบนี้หรือไม่: กรรมการที่กำกับ หรือหัวหน้าฝ่ายบุคคล (บัญชีเว็บยังใช้ได้) */
    public function isSecondEmployee(Employee $approver): bool
    {
        $director = $this->secondDirectorId();
        if ($director) {
            return $director === $approver->id;
        }
        $user = $approver->user;

        return $user !== null && $user->is_active && $this->isSecondApprover($user);
    }

    /** ลำดับที่พนักงานคนนี้อนุมัติได้ตอนนี้: 1, 2 หรือ null = ไม่ใช่คิวของเขา */
    public function stageFor(Employee $approver): ?int
    {
        if (! $this->isPending() || $approver->id === $this->employee_id || $this->isManagedElsewhere() || $this->inLockedPeriod()) {
            return null;
        }
        if ($this->awaitsSecond()) {
            return $this->isSecondEmployee($approver) ? 2 : null;
        }

        return $this->isFirstEmployee($approver) ? 1 : null;
    }

    public function decideAs(Employee $approver, bool $approve, ?string $note = null): void
    {
        if ($approve && $this->secondLevel() !== null && $this->approved1_at === null) {
            $this->forceFill(['approved1_by_employee_id' => $approver->id, 'approved1_at' => now()]);
            if (! $this->isSecondEmployee($approver)) {
                $this->save();

                return;
            }
        }

        $this->forceFill([
            'status' => $approve ? 'approved' : 'rejected',
            'decided_by_employee_id' => $approver->id,
            'decided_at' => now(),
            'decision_note' => $note,
        ])->save();
    }

    /** ผู้อนุมัติลำดับ 1 (ข้อกำหนด 7: การ์ดลำดับ 2 ต้องบอก) — จากเว็บหรือจาก LINE */
    public function getApproved1NameAttribute(): ?string
    {
        return User::find($this->approved1_by)?->name ?? Employee::withTrashed()->find($this->approved1_by_employee_id)?->full_name;
    }

    /** เจ้าของยกเลิกเองได้ขณะรออนุมัติ (ข้อกำหนด 6.4) */
    public function cancelAsOwner(): void
    {
        $this->forceFill(['status' => 'cancelled', 'decided_by_employee_id' => $this->employee_id, 'decided_at' => now()])->save();
    }

    /** คำขอที่รอพนักงานคนนี้อนุมัติใน LINE */
    public function scopeAwaitingEmployee(Builder $query, Employee $approver): Builder
    {
        $query->where('status', 'pending')->where('employee_id', '!=', $approver->id);
        $team = $approver->subordinateIds();
        if ($this->secondLevel() === null) {
            return $this->firstStage($query, $approver, $team);
        }
        // shortcut: เหมือน scopeAwaiting — กรองใบที่รอลำดับ 2 ใน PHP ด้วย stageFor
        $second = (clone $query)->whereNotNull('approved1_at')->get()->filter(fn (self $r) => $r->stageFor($approver) === 2)->modelKeys();

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereNull('approved1_at')->whereIn('employee_id', $team))
            ->orWhereIn('id', $second));
    }

    /** คำขอที่รอ "ฉัน" อนุมัติ */
    public function scopeAwaiting(Builder $query, User $user): Builder
    {
        $module = static::PERMISSION_MODULE;
        $query->where('status', 'pending')->where('employee_id', '!=', $user->employee_id ?? 0);
        if ($this instanceof LeaveRequest && HrRules::value('legacyhr_sync')) {
            $query->where(fn (Builder $q) => $q->whereNull('source')->orWhere('source', '!=', 'legacyhr'));
        }

        $hr = $user->can("{$module}.manage");
        if (! $hr && ! ($user->can("{$module}.approve") && $user->employee)) {
            return $query->whereRaw('1 = 0');
        }
        $first = fn (Builder $q) => $hr ? $q : $this->firstStage($q, $user->employee, $user->employee->subordinateIds());
        if ($this->secondLevel() === null) {
            return $first($query);
        }
        // shortcut: ใบที่รอลำดับ 2 กรองใน PHP ด้วยกฎเดียวกับ isSecondApprover (มีครั้งละไม่กี่ใบ), ถ้าหน้ารายการช้าค่อยย้ายเป็น SQL
        $second = (clone $query)->whereNotNull('approved1_at')->get()->filter->isSecondApprover($user)->modelKeys();

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $first($q->whereNull('approved1_at')))
            ->orWhereIn('id', $second));
    }
}
