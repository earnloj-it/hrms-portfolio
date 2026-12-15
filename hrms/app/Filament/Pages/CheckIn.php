<?php

namespace App\Filament\Pages;

use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\CheckinLocation;
use App\Models\EmployeeDevice;
use App\Services\AttendanceProcessor;
use App\Services\GpsCheckinService;
use App\Support\TimeBar;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use RuntimeException;

/** หน้าลงเวลา GPS สำหรับพนักงาน (มือถือ) — ตรรกะทั้งหมดอยู่ใน GpsCheckinService */
class CheckIn extends Page
{
    use WithFileUploads;

    public const DEVICE_COOKIE = 'acmehrms_device';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?string $navigationLabel = 'ลงเวลา (GPS)';

    protected static ?string $title = 'ลงเวลา';

    protected static ?int $navigationSort = -10;

    protected string $view = 'filament.pages.check-in';

    public $selfie = null;

    #[Locked] // ค่ามาจาก cookie httpOnly เท่านั้น — ถ้าแก้จากเบราว์เซอร์ได้ จะข้าม "1 คน 1 เครื่อง"
    public ?string $deviceToken = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->employee_id && $user->can('checkin.use'));
    }

    public function mount(): void
    {
        // token ประจำเครื่อง เก็บใน cookie (เข้ารหัสโดย Laravel) อายุ 5 ปี — DB เก็บแค่ hash
        $this->deviceToken = request()->cookie(self::DEVICE_COOKIE);
        if (! $this->deviceToken) {
            $this->deviceToken = Str::random(64);
            Cookie::queue(Cookie::make(self::DEVICE_COOKIE, $this->deviceToken, 60 * 24 * 365 * 5, secure: request()->isSecure(), httpOnly: true, sameSite: 'lax'));
        }
    }

    public function device(): ?EmployeeDevice
    {
        try {
            return app(GpsCheckinService::class)->resolveDevice(auth()->user()->employee, $this->deviceToken, request()->userAgent());
        } catch (RuntimeException) {
            return null; // เครื่องของคนอื่น — แจ้งตอนกดลงเวลา
        }
    }

    public function locations(): Collection
    {
        return CheckinLocation::allowedFor(auth()->user()->employee)->with('site')->orderBy('name')->get();
    }

    public function todayPunches(): Collection
    {
        return AttendancePunch::with('checkinLocation')
            ->where('pin', auth()->user()->employee->scan_pin ?? '-')
            ->whereDate('punched_at', today())->orderBy('punched_at')->get();
    }

    /** แท่งเวลาของวันนี้ (ภาษาภาพหลักของระบบ — ดู DESIGN.md) */
    public function todayBar(): array
    {
        $employee = auth()->user()->employee;
        $day = AttendanceDay::with('leaveType')->where('employee_id', $employee->id)->whereDate('work_date', today())->first();

        return TimeBar::for($day, app(AttendanceProcessor::class)->shiftFor($employee), CarbonImmutable::now());
    }

    /** เรียกจาก JS หลังได้พิกัดจากเบราว์เซอร์ */
    public function submit(string $direction, float $latitude, float $longitude, float $accuracy): void
    {
        $this->validate(['selfie' => [config('hr.gps.require_selfie') ? 'required' : 'nullable', 'image', 'max:8192']], [
            'selfie.required' => 'กรุณาถ่ายรูปตัวเองก่อนลงเวลา',
            'selfie.image' => 'ไฟล์ต้องเป็นรูปภาพ',
            'selfie.max' => 'รูปใหญ่เกิน 8MB',
        ]);

        $service = app(GpsCheckinService::class);
        $employee = auth()->user()->employee;

        try {
            $device = $service->resolveDevice($employee, $this->deviceToken, request()->userAgent());
            $punch = $service->checkIn($employee, $device, $direction === 'out' ? 'out' : 'in', $latitude, $longitude, $accuracy, $this->selfie, request()->ip());
        } catch (RuntimeException $e) {
            Notification::make()->title('ลงเวลาไม่สำเร็จ')->body($e->getMessage())->danger()->persistent()->send();

            return;
        }

        $this->selfie = null;
        Notification::make()
            ->title(($direction === 'out' ? 'ลงเวลาออก ' : 'ลงเวลาเข้า ').$punch->punched_at->format('H:i'))
            ->body("ที่ {$punch->checkinLocation->name} (ห่างจุด {$punch->distance_m} ม.)")
            ->success()->send();
    }
}
