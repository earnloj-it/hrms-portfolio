<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CheckinLocation extends Model
{
    protected $fillable = ['site_id', 'name', 'latitude', 'longitude', 'radius_m', 'allow_all_employees', 'is_active'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'allow_all_employees' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class);
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class);
    }

    /** ไซต์งานอื่นที่ได้สิทธิ์เพิ่ม (นอกจากไซต์เจ้าของจุดใน site_id) */
    public function sites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class);
    }

    /**
     * จุดที่พนักงานคนนี้ลงเวลาได้: จุดของไซต์ตัวเอง + จุดที่เปิดให้ทุกคน + จุดที่ได้รับสิทธิ์รายคน
     * + จุดที่เปิดให้หน่วยงาน (หรือหน่วยงานแม่) / ไซต์งานที่สังกัดอยู่ตอนนี้
     */
    public function scopeAllowedFor(Builder $query, Employee $employee): Builder
    {
        // หน่วยงานของพนักงาน + หน่วยงานแม่ทุกชั้น — จุดที่เปิดให้หน่วยงานแม่ครอบคลุมหน่วยงานย่อย
        $departmentIds = [];
        for ($id = $employee->department_id; $id && ! in_array($id, $departmentIds, true); $id = Department::whereKey($id)->value('parent_id')) {
            $departmentIds[] = $id;
        }

        return $query->where('is_active', true)->where(function (Builder $q) use ($employee, $departmentIds) {
            $q->where('allow_all_employees', true)
                ->orWhereHas('employees', fn (Builder $e) => $e->whereKey($employee->id));
            if ($departmentIds) {
                $q->orWhereHas('departments', fn (Builder $d) => $d->whereKey($departmentIds));
            }
            if ($employee->site_id) {
                $q->orWhere('site_id', $employee->site_id)
                    ->orWhereHas('sites', fn (Builder $s) => $s->whereKey($employee->site_id));
            }
        });
    }

    /** ระยะทาง (เมตร) จากพิกัดที่ให้ถึงจุดนี้ — Haversine */
    public function distanceTo(float $latitude, float $longitude): int
    {
        $earth = 6371000;
        $dLat = deg2rad($latitude - $this->latitude);
        $dLng = deg2rad($longitude - $this->longitude);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($this->latitude)) * cos(deg2rad($latitude)) * sin($dLng / 2) ** 2;

        return (int) round($earth * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
