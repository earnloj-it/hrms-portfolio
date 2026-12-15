<?php

namespace App\Models;

use App\Support\DataScope;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'employee_id',
        'is_active',
        'must_change_password',
    ];

    protected $attributes = [
        'is_active' => true,
        'must_change_password' => false,
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'email', 'employee_id', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public const LOGIN_DOMAIN = 'hr.example.com';

    /** "65005" → "65005@hr.example.com" (บัญชีพนักงานเข้าด้วยรหัสพนักงาน) · ถ้าเป็นอีเมลอยู่แล้วคืนตามเดิม */
    public static function loginEmail(string $input): string
    {
        $input = strtolower(trim($input));

        return str_contains($input, '@') ? $input : $input.'@'.self::LOGIN_DOMAIN;
    }

    /** ชื่อที่ใช้เข้าระบบ สำหรับแสดงผล */
    public function getLoginNameAttribute(): string
    {
        return str_ends_with($this->email, '@'.self::LOGIN_DOMAIN) ? strstr($this->email, '@', true) : $this->email;
    }

    /** หัวหน้าฝ่ายบุคคล — ผู้อนุมัติลำดับ 2 ที่เป็น "ฝ่ายบุคคล" (ข้อกำหนด 5.3) · HR Officer บันทึกแทนลำดับ 1 ได้แต่ไม่ใช่ลำดับ 2 */
    public const HR_HEAD_ROLES = ['hr_manager', 'hr'];

    /** role ที่ IT สลับไปดูหน้าจอได้ (บทบาทตามแบบหน้าจอ ธ.ค. 2569) — ดู route view-as */
    public const VIEW_AS_ROLES = ['hr_officer', 'hr_manager', 'executive'];

    /** บัญชีที่ผูกกับพนักงานพ้นสภาพแล้ว (หรือเลยวันพ้นสภาพ) เข้าเว็บไม่ได้ทันที ไม่ต้องรอ IT ปิดบัญชี */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && ($this->employee?->canUseLiff() ?? true);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function scopes(): HasMany
    {
        return $this->hasMany(UserScope::class);
    }

    /** มอบ role นี้ให้คนอื่น (หรือแก้บัญชีที่ถือ role นี้) ได้ไหม: ต้องมีสิทธิ์ครบทุกข้อของ role นั้นเอง — กัน HR เพิ่มสิทธิ์เงินเดือนให้ตัวเอง */
    public function canGrant(Role $role): bool
    {
        return $this->hasRole('super_admin')
            || ($role->name !== 'super_admin' && $role->permissions->every(fn ($permission) => $this->can($permission->name)));
    }

    /** ขอบเขตข้อมูลที่กว้างที่สุดจากทุก role ของผู้ใช้ */
    public function dataScope(): string
    {
        return DataScope::widest($this->roles->pluck('data_scope'));
    }
}
