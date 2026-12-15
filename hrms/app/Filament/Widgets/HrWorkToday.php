<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\AttendanceReport;
use App\Filament\Pages\PendingWork;
use App\Filament\Resources\Devices\DeviceResource;
use App\Filament\Resources\PayPeriods\PayPeriodResource;
use App\Filament\Resources\WarningLetters\WarningLetterResource;
use App\Models\AttendanceDay;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\OtRequest;
use App\Models\PayPeriod;
use App\Models\TimeAdjustment;
use App\Models\WarningLetter;
use App\Support\HrRules;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/**
 * "งานวันนี้" ของฝ่ายบุคคล (แบบหน้าจอ ธ.ค. 2569 หน้า 3): งานค้างเทียบกำหนดเวลา → ท่อเอกสารอนุมัติ → งานย่อย → ปิดงวด → กำหนดการ 14 วัน
 * กำลังคนวันนี้อยู่ใน TeamToday ถัดลงไป · ช่องที่โมดูลยังไม่สร้าง (OCR, ลดหย่อนภาษี, เงินกู้ ฯลฯ) แสดงว่า "ยังไม่เปิดใช้"
 */
class HrWorkToday extends Widget
{
    /** กำหนดเวลาต่อ 1 ลำดับอนุมัติของใบลา/ใบบันทึกเวลา (ชม.) — OT ต้องอนุมัติก่อน 16:30 ของวันทำ OT */
    public const SLA_HOURS = 48;

    protected static ?int $sort = 0;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.hr-work-today';

    public static function canView(): bool
    {
        return auth()->user()?->can('leave.manage') ?? false;
    }

    /**
     * คำขอที่ยังรออนุมัติทั้งบริษัท พร้อมกำหนดเวลาของลำดับที่ค้างอยู่
     *
     * @return Collection<int, array{kind: string, stage: int, since: CarbonInterface, due: CarbonInterface, state: string}>
     */
    public function queue(): Collection
    {
        $now = CarbonImmutable::now();
        $rows = collect();
        foreach (['leave' => LeaveRequest::class, 'adjust' => TimeAdjustment::class] as $kind => $model) {
            // ใบลาที่ยังจัดการใน LegacyHR ไม่ใช่งานค้างของระบบนี้ (กฎเดียวกับ IsApprovable::awaiting)
            $external = $kind === 'leave' && HrRules::value('legacyhr_sync');
            foreach ($model::where('status', 'pending')->when($external, fn ($q) => $q->where(fn ($q) => $q->whereNull('source')->orWhere('source', '!=', 'legacyhr')))->get(['id', 'created_at', 'approved1_at']) as $r) {
                $since = CarbonImmutable::parse($r->approved1_at ?? $r->created_at);
                $rows->push(['kind' => $kind, 'stage' => $r->approved1_at ? 2 : 1, 'since' => $since, 'due' => $since->addHours(self::SLA_HOURS)]);
            }
        }
        foreach (OtRequest::where('status', 'pending')->get(['id', 'created_at', 'work_date']) as $r) {
            $rows->push(['kind' => 'ot', 'stage' => 1, 'since' => CarbonImmutable::parse($r->created_at), 'due' => CarbonImmutable::parse($r->work_date)->setTime(16, 30)]);
        }

        return $rows->map(fn (array $row) => $row + ['state' => match (true) {
            $row['due']->lt($now) => 'over',
            $row['due']->isSameDay($now) => 'today',
            default => 'ok',
        }]);
    }

    /** อายุของรายการที่ค้างนานสุด เช่น "นานสุด 52 ชม." */
    public function oldest(Collection $rows): string
    {
        $since = $rows->min('since');
        if (! $since) {
            return 'ไม่มีค้าง';
        }
        $hours = (int) $since->diffInHours(now());

        return 'นานสุด '.($hours >= 72 ? intdiv($hours, 24).' วัน' : $hours.' ชม.');
    }

    /** @return array<int, array{label: string, count: ?int, note: string, state: string}> ท่อเอกสารอนุมัติ (ใบลา ใบบันทึกเวลา คำขอ OT) */
    public function pipeline(): array
    {
        $queue = $this->queue();
        $box = fn (string $label, Collection $rows) => ['label' => $label, 'count' => $rows->count(), 'note' => $this->oldest($rows), 'state' => $this->worst($rows)];
        $closed = collect([LeaveRequest::class, OtRequest::class, TimeAdjustment::class])
            ->sum(fn (string $model) => $model::where('status', '!=', 'pending')->whereDate('decided_at', today())->count());

        return [
            $box('รอหัวหน้า / PM (ลำดับ 1)', $queue->where('stage', 1)),
            $box('รอ HR / กรรมการ (ลำดับ 2)', $queue->where('stage', 2)),
            ['label' => 'รอ HR บันทึกเวลา', 'count' => null, 'note' => 'ระบบบันทึกให้เองเมื่ออนุมัติ', 'state' => 'ok'],
            ['label' => 'ปิดแล้ววันนี้', 'count' => $closed, 'note' => 'อนุมัติหรือไม่อนุมัติแล้ว', 'state' => 'done'],
        ];
    }

    /** @return array<int, array{label: string, count: ?int, note: string, state: string, url: ?string}> งานย่อยตามแบบ — state "off" = โมดูลยังไม่เปิดใช้ */
    public function cards(): array
    {
        $queue = $this->queue();
        $user = auth()->user();
        $card = fn (string $label, Collection $rows, string $kind) => ['label' => $label, 'count' => $rows->count(), 'note' => $this->oldest($rows), 'state' => $this->worst($rows), 'url' => PendingWork::getUrl(['kind' => $kind])];
        $off = fn (string $label) => ['label' => $label, 'count' => null, 'note' => 'ยังไม่เปิดใช้', 'state' => 'off', 'url' => null];
        $offline = Device::where('is_active', true)->get()->reject->isOnline()->count();
        $incomplete = AttendanceDay::where('status', 'incomplete')->whereDate('work_date', '>=', $this->currentPeriod()->start_date)->whereDate('work_date', '<', today())->count();
        $drafts = WarningLetter::where('status', 'pending')->count();

        return [
            $card('ใบลารออนุมัติลำดับ 2', $queue->where('kind', 'leave')->where('stage', 2), 'leave'),
            $off('ประวัติพนักงานไม่ครบ'),
            ['label' => 'เครื่องสแกนออฟไลน์', 'count' => $offline, 'note' => $offline ? 'แจ้ง IT ภายใน 30 นาที' : 'ออนไลน์ครบ', 'state' => $offline ? 'over' : 'ok', 'url' => $user->can('device.view') ? DeviceResource::getUrl() : null],
            $card('ใบบันทึกเวลารออนุมัติ', $queue->where('kind', 'adjust'), 'adjust'),
            ['label' => 'สแกนไม่ครบรอตรวจ', 'count' => $incomplete, 'note' => 'งวดนี้ · ตรวจก่อนปิดงวด', 'state' => $incomplete ? 'today' : 'ok', 'url' => AttendanceReport::getUrl()],
            $card('คำขอ OT รออนุมัติ', $queue->where('kind', 'ot'), 'ot'),
            $off('ข้อโต้แย้งรายการหัก'),
            $off('ผล OCR ไม่ผ่าน'),
            $off('ลดหย่อนภาษีรอตรวจหลักฐาน'),
            $off('คำขอกู้รอตรวจคุณสมบัติ'),
            ['label' => 'ร่างใบเตือนรอออก', 'count' => $drafts, 'note' => 'ตรวจแล้วกดออกใบเตือน', 'state' => 'ok', 'url' => $user->can('warning.view') ? WarningLetterResource::getUrl() : null],
        ];
    }

    /** @return array{label: string, end: CarbonInterface, days: int, progress: int, steps: array<int, array{text: string, note: string, state: string}>, url: ?string} งวดที่กำลังเดินอยู่ + 5 ขั้นปิดงวดตามแบบ */
    public function period(): array
    {
        $period = $this->currentPeriod();
        $pending = array_sum($period->pendingCounts());
        $length = max(1, (int) $period->start_date->diffInDays($period->end_date));

        return [
            'label' => $period->label,
            'end' => $period->end_date,
            'days' => max(0, (int) today()->diffInDays($period->end_date, false)),
            'progress' => min(100, max(0, (int) round($period->start_date->diffInDays(today(), false) / $length * 100))),
            'steps' => [
                ['text' => 'แจ้งรายการค้างก่อนปิดงวด', 'note' => 'ยังไม่เปิดใช้', 'state' => 'off'],
                ['text' => 'ตรวจรายการค้างของงวด', 'note' => $pending ? "ค้าง {$pending} รายการ" : 'ไม่มีค้าง', 'state' => $pending ? 'today' : 'done'],
                ['text' => 'HR ยืนยัน คำนวณสรุปรายคน', 'note' => 'ยังไม่เปิดใช้', 'state' => 'off'],
                ['text' => 'HR Manager อนุมัติ ล็อกงวด', 'note' => $period->isLocked() ? 'ล็อกแล้ว' : 'ยังไม่ล็อก', 'state' => $period->isLocked() ? 'done' : 'ok'],
                ['text' => 'ส่งไฟล์เวลาและ OT ให้บัญชี', 'note' => 'ยังไม่เปิดใช้', 'state' => 'off'],
            ],
            'url' => auth()->user()->can('period.view') ? PayPeriodResource::getUrl() : null,
        ];
    }

    /** งวดที่วันนี้อยู่ใน (หลังวันตัดยอด = งวดของเดือนถัดไป) */
    private function currentPeriod(): PayPeriod
    {
        $period = PayPeriod::forMonth(now()->year, now()->month);
        $next = now()->addMonthNoOverflow();

        return today()->gt($period->end_date) ? PayPeriod::forMonth($next->year, $next->month) : $period;
    }

    private function worst(Collection $rows): string
    {
        return $rows->contains('state', 'over') ? 'over' : ($rows->contains('state', 'today') ? 'today' : 'ok');
    }

    /** @return Collection<int, array{date: CarbonInterface, text: string}> วันหยุด / ครบทดลองงาน / ตัดงวด ใน 14 วันข้างหน้า */
    public function upcoming(): Collection
    {
        [$from, $to] = [today(), today()->addDays(14)];
        $period = $this->currentPeriod();

        return collect()
            ->merge(Holiday::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get()->map(fn (Holiday $h) => ['date' => $h->date, 'text' => 'วันหยุด: '.$h->label()]))
            ->merge(Employee::where('status', 'probation')->whereDate('probation_end_date', '>=', $from)->whereDate('probation_end_date', '<=', $to)->get()
                ->groupBy(fn (Employee $e) => $e->probation_end_date->toDateString())
                ->map(fn (Collection $people) => ['date' => $people->first()->probation_end_date, 'text' => 'ครบประเมินทดลองงาน '.$people->count().' คน ('.$people->pluck('employee_code')->join(', ').')'])->values())
            ->when($period->end_date->betweenIncluded($from, $to), fn (Collection $c) => $c->push(['date' => $period->end_date, 'text' => 'วันตัดงวด '.$period->label]))
            ->sortBy('date')->values();
    }
}
