<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends Model
{
    // adms_site = ชื่อไซต์เดียวกันในระบบค่าแรงคนงาน (ADMS) — ใช้เทียบ OT โฟร์แมนกับคนงานในหน้าฝ่ายบริหาร
    protected $fillable = ['code', 'name', 'type', 'is_active', 'adms_site'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** PM ของไซต์ = หัวหน้าของหน่วยงานโครงการที่ผูกกับไซต์นี้ — อนุมัติ OT เย็นคนขับรถที่สแกนครั้งสุดท้ายที่ไซต์นี้ */
    public function getPmAttribute(): ?Employee
    {
        return Department::where('site_id', $this->id)->where('type', 'project')->whereNotNull('head_employee_id')->orderBy('code')->first()?->head;
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }
}
