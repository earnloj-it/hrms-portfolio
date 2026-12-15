<?php

namespace App\Models;

use App\Support\DataScope;
use App\Support\HrRules;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Employee extends Model
{
    use LogsActivity, SoftDeletes;

    public const TYPES = ['monthly' => 'รายเดือน', 'daily' => 'รายวัน', 'lumpsum' => 'เหมาจ่าย', 'parttime' => 'พาร์ตไทม์'];

    public const STATUSES = ['probation' => 'ทดลองงาน', 'active' => 'ประจำ', 'resigned' => 'พ้นสภาพ'];

    protected $fillable = [
        'employee_code', 'scan_pin', 'prefix', 'first_name', 'last_name', 'nickname', 'name_en',
        'national_id', 'birth_date', 'gender', 'phone', 'email',
        'department_id', 'position_id', 'site_id', 'shift_id', 'holiday_calendar', 'scan_exempt', 'manager_id', 'director_id',
        'employment_type', 'status', 'start_date', 'probation_end_date', 'end_date', 'photo_path', 'documents',
        'ot_cap_group', 'ot_cap_amount',
    ];

    /** กลุ่มเพดาน OT (เงินเดือน + OT ไม่เกิน) — ตัวเลขอยู่ที่หน้า "กฎบริษัท" */
    public const OT_CAP_GROUPS = ['general' => 'พนักงานทั่วไป', 'senior' => 'Draft / วิศวกร / หัวหน้างาน'];

    // ค่าเริ่มต้นเดียวกับ DB — ให้ model ที่เพิ่ง create (ยังไม่ refresh) ใช้คำนวณโควตา/กติกาได้ถูก
    protected $attributes = ['employment_type' => 'monthly', 'status' => 'active', 'ot_cap_group' => 'general', 'holiday_calendar' => 'office'];

    protected $hidden = ['national_id', 'line_link_code'];

    protected function casts(): array
    {
        return [
            'national_id' => 'encrypted',
            'birth_date' => 'date',
            'start_date' => 'date',
            'probation_end_date' => 'date',
            'end_date' => 'date',
            'ot_cap_amount' => 'decimal:2',
            'scan_exempt' => 'boolean',
            'documents' => 'array',
            'line_linked_at' => 'datetime',
            'line_link_code_expires_at' => 'datetime',
        ];
    }

    // หน่วยงานเปลี่ยน = เก็บประวัติการย้ายเสมอ (หน้าพนักงาน, ฟอร์มแก้ไข, เส้นดึง LegacyHR) — ดู DepartmentMove
    protected static function booted(): void
    {
        // สายอนุมัติและไซต์ตามหน่วยงาน: เว้นว่าง หรือย้ายหน่วยงานขณะที่ยังใช้ค่าของหน่วยงานเดิม → ใช้ค่าของหน่วยงานใหม่ · ค่าที่ตั้งต่างไว้ = ข้อยกเว้นรายคน คงเดิม
        static::saving(function (Employee $employee) {
            $moved = ! $employee->exists || $employee->isDirty('department_id');
            if (! $moved && ! $employee->isDirty(['manager_id', 'director_id'])) {
                return;
            }
            $now = Department::find($employee->department_id);
            $was = $moved ? Department::find($employee->getOriginal('department_id')) : null;
            $line = array_combine(['manager_id', 'director_id'], $now?->lineFor($employee->id) ?? [null, null]);
            $old = array_combine(['manager_id', 'director_id'], $was?->lineFor($employee->id) ?? [null, null]);
            foreach ($line as $field => $approver) {
                $follows = $employee->isDirty($field) ? $employee->$field === null : $moved && ($employee->$field === null || $old[$field] == $employee->$field);
                if ($follows) {
                    $employee->$field = $approver;
                }
            }
            if ($moved && $now?->site_id && ! $employee->isDirty('site_id') && (! $employee->site_id || $employee->site_id == $was?->site_id)) {
                $employee->site_id = $now->site_id;
            }
        });
        static::updated(function (Employee $employee) {
            if ($employee->wasChanged('department_id')) {
                DepartmentMove::record($employee, $employee->getOriginal('department_id'), $employee->department_id);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        // ไม่ log ค่าเลขบัตร (แม้เข้ารหัส) — บันทึกแค่ว่ามีการแก้
        return LogOptions::defaults()->logFillable()->logExcept(['national_id'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->prefix}{$this->first_name} {$this->last_name}");
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** ต้องสแกนนิ้วไหม — ยกเว้นทั้งหน่วยงาน (ฝ่ายบริหาร) หรือยกเว้นรายคน (scan_exempt); คนที่ยังไม่ระบุหน่วยงาน = ต้องสแกน */
    public function requiresScan(): bool
    {
        return ! $this->scan_exempt && ($this->department?->requires_scan ?? true);
    }

    /** พนักงานขับรถทุกประเภทรถ (ข้อกำหนด 4.7 DRV_POSITIONS) — ดูจากชื่อตำแหน่ง */
    public function isDriver(): bool
    {
        return str_contains((string) $this->position?->name, config('hr.driver_position_keyword'));
    }

    /** ฝ่ายจัดซื้อ: สั่ง OT เย็นให้พนักงานขับรถ (ผู้ใช้กำหนด 14 ธ.ค. 2569) */
    public function isPurchasing(): bool
    {
        return $this->department?->name === config('hr.purchasing_department');
    }

    /** @return Collection<int, self> */
    public static function drivers(): Collection
    {
        return self::where('status', '!=', 'resigned')->whereHas('position', fn (Builder $q) => $q->where('name', 'like', '%'.config('hr.driver_position_keyword').'%'))
            ->orderBy('employee_code')->get();
    }

    public function departmentMoves(): HasMany
    {
        return $this->hasMany(DepartmentMove::class)->orderByDesc('effective_date')->orderByDesc('id');
    }

    /**
     * ย้ายหน่วยงาน — ไซต์งานย้ายตามถ้าเดิมไซต์ตรงกับหน่วยงานเก่า (กติกาเดียวกับเส้นดึง LegacyHR)
     * คืน false ถ้าอยู่หน่วยงานนั้นอยู่แล้ว
     */
    public function moveTo(Department $department, array $context = []): bool
    {
        if ((int) $this->department_id === (int) $department->id) {
            return false;
        }
        $follows = $this->site_id === $this->department?->site_id;
        $moved = DepartmentMove::during($context, fn () => $this->update(
            ['department_id' => $department->id] + ($follows && $department->site_id ? ['site_id' => $department->site_id] : [])
        ));
        $this->unsetRelation('department');

        return $moved;
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    /** สายอนุมัติของคนนี้ต่างจากที่หน่วยงานตั้งไว้ (ข้อยกเว้นรายคน) */
    public function hasOwnLine(): bool
    {
        return $this->department !== null && [$this->manager_id, $this->director_id] != $this->department->lineFor($this->id);
    }

    /** กรรมการที่กำกับสายงาน — ผู้อนุมัติลำดับ 2 ของลากิจ/พักร้อน */
    public function director(): BelongsTo
    {
        return $this->belongsTo(self::class, 'director_id');
    }

    public function salaries(): HasMany
    {
        return $this->hasMany(EmployeeSalary::class);
    }

    public function payItems(): HasMany
    {
        return $this->hasMany(EmployeePayItem::class);
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /** "ใครหักอะไร" — ดู App\Support\Deductions */
    public function deductions(): HasMany
    {
        return $this->hasMany(EmployeeDeduction::class);
    }

    public function payrollInputs(): HasMany
    {
        return $this->hasMany(PayrollInput::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function warningLetters(): HasMany
    {
        return $this->hasMany(WarningLetter::class);
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /**
     * ออกรหัสยืนยันผูกบัญชี LINE (ข้อกำหนด 9.6) — คืนรหัส 6 หลักให้ HR ส่งต่อพนักงาน ใช้ได้ครั้งเดียวภายใน 7 วัน
     * ฐานข้อมูลเก็บเฉพาะ hash; ออกใหม่ = รหัสเก่าใช้ไม่ได้; ผูกใหม่ = แทนบัญชี LINE เดิม (เปลี่ยนเครื่อง/เปลี่ยนบัญชี)
     */
    public function issueLineLinkCode(): string
    {
        $code = (string) random_int(100000, 999999);
        $this->forceFill(['line_link_code' => Hash::make($code), 'line_link_code_expires_at' => now()->addDays(7)])->save();
        activity()->performedOn($this)->causedBy(auth()->user())->log('ออกรหัสผูกบัญชี LINE');

        return $code;
    }

    /** ใช้ LIFF (และเว็บ ถ้ามีบัญชี) ได้ถึงวันพ้นสภาพ — ไม่ต้องรอใครมาตัดการผูกบัญชี */
    public function canUseLiff(): bool
    {
        return $this->status !== 'resigned' && ! $this->end_date?->lt(today());
    }

    /** หัวหน้าในสายที่ยังทำงานอยู่ — ข้ามคนที่พ้นสภาพขึ้นไปทีละชั้น (ใช้ส่งการ์ดอนุมัติ) */
    public function activeManager(): ?self
    {
        $seen = [$this->id];
        $boss = $this->manager;
        while ($boss && ! $boss->canUseLiff() && ! in_array($boss->id, $seen, true)) {
            $seen[] = $boss->id;
            $boss = $boss->manager;
        }

        return $boss?->canUseLiff() ? $boss : null;
    }

    /**
     * อยู่ในช่วงทดลองงาน ณ วันที่นั้นหรือไม่ — ใช้วันผ่านทดลองงานถ้ามี,
     * ไม่มีก็นับ 119 วันจากวันเริ่มงาน (ระเบียบ 5.11.1), ไม่มีทั้งคู่ใช้สถานะปัจจุบัน
     */
    public function isOnProbation(CarbonInterface $date): bool
    {
        if ($this->probation_end_date) {
            return $date->lt($this->probation_end_date->startOfDay());
        }
        if ($this->start_date) {
            return $date->lt($this->start_date->startOfDay()->addDays((int) HrRules::value('probation_days')));
        }

        return $this->status === 'probation';
    }

    /** พ้นวันผ่านทดลองงานแล้ว → สถานะเป็นประจำเอง (งานตั้งเวลารายวัน) · ต่อทดลองงาน = HR เลื่อนวันผ่านทดลองงาน — คืนจำนวนคนที่เปลี่ยน */
    public static function confirmPassedProbation(): int
    {
        return self::where('status', 'probation')->get()
            ->reject(fn (Employee $e) => $e->isOnProbation(today()))
            ->each->update(['status' => 'active'])->count();
    }

    /** เงินเดือนฐานที่มีผล ณ วันที่นั้น (null = ยังไม่ได้นำเข้า) — ผู้เรียกต้องตรวจสิทธิ์ salary.view เอง */
    public function salaryOn(CarbonInterface $date): ?float
    {
        $salary = $this->salaries()->whereDate('effective_date', '<=', $date)->orderByDesc('effective_date')->value('base_salary');

        return $salary === null ? null : (float) $salary;
    }

    /** id ลูกทีมทุกชั้นใต้สายบังคับบัญชา */
    public function subordinateIds(): array
    {
        $all = [];
        $frontier = [$this->id];
        while ($frontier) {
            $frontier = self::whereIn('manager_id', $frontier)->whereNotIn('id', $all)->pluck('id')->all();
            $all = array_merge($all, $frontier);
        }

        return $all;
    }

    /** จำกัดรายการพนักงานตามขอบเขตข้อมูลของผู้ใช้ (role.data_scope + user_scopes) */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $scope = $user->dataScope();
        if ($scope === DataScope::ALL) {
            return $query;
        }

        $me = $user->employee;
        $extraDepartments = $user->scopes->where('scope_type', 'department')->pluck('scope_id')->all();
        $extraSites = $user->scopes->where('scope_type', 'site')->pluck('scope_id')->all();

        return $query->where(function (Builder $q) use ($scope, $me, $extraDepartments, $extraSites) {
            $q->whereRaw('1 = 0');

            if ($me) {
                $q->orWhere('employees.id', $me->id);

                if ($scope !== DataScope::SELF) {
                    $q->orWhereIn('employees.id', $me->subordinateIds());
                }
                if ($scope === DataScope::DEPARTMENT && $me->department_id) {
                    $q->orWhereIn('employees.department_id', Department::withDescendantIds([$me->department_id]));
                }
                if ($scope === DataScope::SITE && $me->site_id) {
                    $q->orWhere('employees.site_id', $me->site_id);
                }
            }

            if ($extraDepartments) {
                $q->orWhereIn('employees.department_id', Department::withDescendantIds($extraDepartments));
            }
            if ($extraSites) {
                $q->orWhereIn('employees.site_id', $extraSites);
            }
        });
    }
}
