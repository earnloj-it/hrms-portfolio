<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    public const TYPES = ['office' => 'ฝ่ายสำนักงาน/ส่วนกลาง', 'project' => 'ฝ่ายก่อสร้างโครงการ'];

    protected $fillable = ['code', 'name', 'type', 'site_id', 'parent_id', 'is_active', 'requires_scan', 'head_employee_id', 'director_employee_id'];

    // requires_scan = false: คนในหน่วยงานนี้ไม่ต้องสแกนนิ้ว (ฝ่ายบริหาร) — วันทำงานนับว่ามาปกติ ไม่คิดสาย/ขาด
    protected $attributes = ['type' => 'office', 'requires_scan' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'requires_scan' => 'boolean'];
    }

    // เปลี่ยนหัวหน้า/กรรมการ/ไซต์ของหน่วยงาน → คนที่ใช้ตามหน่วยงานอยู่เปลี่ยนตาม · ข้อยกเว้นรายคนคงเดิม
    protected static function booted(): void
    {
        static::updated(function (Department $department) {
            if (! $department->wasChanged(['head_employee_id', 'director_employee_id', 'site_id'])) {
                return;
            }
            $was = (new self)->setRawAttributes($department->getOriginal());
            foreach ($department->employees()->get() as $e) {
                [$manager, $director] = $department->lineFor($e->id);
                [$oldManager, $oldDirector] = $was->lineFor($e->id);
                $e->update([
                    'manager_id' => $e->manager_id == $oldManager ? $manager : $e->manager_id,
                    'director_id' => $e->director_id == $oldDirector ? $director : $e->director_id,
                    'site_id' => $e->site_id == $was->site_id && $department->site_id ? $department->site_id : $e->site_id,
                ]);
            }
        });
    }

    /** สายอนุมัติของพนักงานในหน่วยงานนี้ [ลำดับ 1, กรรมการที่กำกับ] — หัวหน้าหน่วยงานเอง (หรือหน่วยงานไม่มีหัวหน้า) ขึ้นตรงกรรมการ */
    public function lineFor(?int $employeeId): array
    {
        $director = $this->director_employee_id == $employeeId ? null : $this->director_employee_id;
        $head = $this->head_employee_id && $this->head_employee_id != $employeeId ? $this->head_employee_id : $director;

        return [$head, $director];
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'head_employee_id');
    }

    public function director(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'director_employee_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** ชื่อสั้นสำหรับแถบเลือกหน่วยงาน — ตัดคำนำ "ฝ่ายก่อสร้างโครงการ" ที่ซ้ำกันทุกโครงการออก */
    public function getShortNameAttribute(): string
    {
        $short = trim((string) preg_replace('/^ฝ่ายก่อสร้างโครงการ\s*/u', '', (string) $this->name));

        return $short !== '' ? $short : (string) $this->name;
    }

    /** id ของแผนกนี้ + แผนกย่อยทุกชั้น */
    public static function withDescendantIds(array $ids): array
    {
        $all = $ids;
        $frontier = $ids;
        while ($frontier) {
            $frontier = self::whereIn('parent_id', $frontier)->whereNotIn('id', $all)->pluck('id')->all();
            $all = array_merge($all, $frontier);
        }

        return $all;
    }
}
