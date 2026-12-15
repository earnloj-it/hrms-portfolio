<?php

namespace App\Http\Controllers\Liff;

use App\Filament\Pages\CheckIn;
use App\Http\Middleware\LiffEmployee;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\CheckinLocation;
use App\Models\Employee;
use App\Models\EmployeeFace;
use App\Models\Holiday;
use App\Models\HrNotification;
use App\Models\OtRequest;
use App\Models\PayPeriod;
use App\Models\ScanCheck;
use App\Models\TimeAdjustment;
use App\Services\AttendanceProcessor;
use App\Services\FaceService;
use App\Services\GpsCheckinService;
use App\Services\WorkSchedule;
use App\Support\LiffRequests;
use App\Support\ThaiDate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/** เมนู "แจ้งเวลา": ใบบันทึกเวลา (ข้อกำหนด 5) และขอทำ OT (ข้อกำหนด 4.5) */
class TimeController
{
    private const POINT_LABELS = ['in' => 'เข้างาน', 'break_out' => 'พักกลางวัน', 'break_in' => 'กลับเข้างาน', 'out' => 'เลิกงาน'];

    /** ยื่นใบบันทึกเวลาย้อนหลังได้ไม่เกินกี่วันทำงาน (ข้อกำหนด 5.2) — เกินนี้ติดต่อฝ่ายบุคคล */
    private const ADJUST_RETRO_WORKDAYS = 2;

    private const OT_CUTOFF = '16:30';

    private const OT_WEEK_CAP_MINUTES = 36 * 60;

    /** สแกนที่ห่างจากจุดสแกนของกะไม่เกินนี้ นับเป็นการสแกนของจุดนั้น (ข้อกำหนด 4.6 SCAN_TOLERANCE) */
    private const SCAN_TOLERANCE_MINUTES = 60;

    public function __construct(private AttendanceProcessor $processor) {}

    public function index(Request $request): View
    {
        $employee = LiffEmployee::of($request);
        $since = today()->subDays(45);

        return view('liff.time.index', [
            'adjustments' => TimeAdjustment::where('employee_id', $employee->id)->whereDate('work_date', '>=', $since)->orderByDesc('work_date')->orderBy('punch_time')->get(),
            'ots' => OtRequest::where('employee_id', $employee->id)->whereDate('work_date', '>=', $since)->orderByDesc('work_date')->get(),        ]);
    }

    public function adjustForm(Request $request): View
    {
        $employee = LiffEmployee::of($request);
        $earliest = self::earliestAdjustDate($employee);
        $date = $request->date('work_date');
        $date = $date && $date->between($earliest, today()->addDays(30)) ? CarbonImmutable::parse($date) : CarbonImmutable::today();

        return view('liff.time.adjust', [
            'date' => $date, 'earliest' => $earliest,
            'points' => $this->points($employee),
            'day' => AttendanceDay::where('employee_id', $employee->id)->whereDate('work_date', $date)->first(),
            'taken' => TimeAdjustment::where('employee_id', $employee->id)->whereDate('work_date', $date)->whereIn('status', ['pending', 'approved'])
                ->pluck('punch_time')->map(fn (string $time) => substr($time, 0, 5))->all(),
            'scanned' => $this->scannedPoints($employee, $date, $this->points($employee)),
            // T03 เครื่องเสีย/ขาดการติดต่อ ขึ้นเฉพาะเมื่อเครื่องสแกน offline จริงในวันนั้น
            'causes' => TimeAdjustment::scannerDown($employee, $date) ? TimeAdjustment::CAUSES : array_diff_key(TimeAdjustment::CAUSES, ['T03' => 0]),
        ]);
    }

    public function adjustStore(Request $request): RedirectResponse
    {
        $employee = LiffEmployee::of($request);
        $points = $this->points($employee);
        $input = $request->validate([
            'work_date' => ['required', 'date'],
            'points' => ['required', 'array', 'min:1'],
            'points.*' => [Rule::in(array_keys($points))],
            'cause' => ['required', Rule::in(array_keys(TimeAdjustment::CAUSES))],
            'detail' => [Rule::requiredIf(fn () => in_array($request->input('cause'), ['T04', 'T05'], true)), 'nullable', 'string', 'max:500'],
            'attachment' => [Rule::requiredIf(fn () => in_array($request->input('cause'), ['T03', 'T04', 'T05'], true)), 'nullable', 'file', 'max:4096', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
        ], attributes: ['work_date' => 'วันที่', 'points' => 'จุดเวลาที่ไม่ได้สแกน', 'cause' => 'สาเหตุ', 'detail' => 'สถานที่และรายละเอียดงาน', 'attachment' => 'หลักฐาน']);
        $date = CarbonImmutable::parse($input['work_date']);

        $error = match (true) {
            ! $employee->scan_pin => 'ยังไม่มีรหัสบนเครื่องสแกนของคุณในระบบ กรุณาติดต่อฝ่ายบุคคล',
            $date->lt(self::earliestAdjustDate($employee)) => 'ยื่นย้อนหลังได้ไม่เกิน '.self::ADJUST_RETRO_WORKDAYS.' วันทำงาน เกินกำหนดกรุณาติดต่อฝ่ายบุคคล',
            $date->gt(today()) && ! in_array($input['cause'], ['T04', 'T05'], true) => 'ยื่นล่วงหน้าได้เฉพาะงานนอกสถานที่หรือประชุมนอกบริษัท',
            $date->gt(today()->addDays(30)) => 'ยื่นล่วงหน้าได้ไม่เกิน 30 วัน',
            $input['cause'] === 'T03' && ! TimeAdjustment::scannerDown($employee, $date) => 'เครื่องสแกนทำงานปกติในวันดังกล่าว กรุณาเลือกสาเหตุอื่น',
            PayPeriod::isRangeLocked($date, $date) => 'วันที่อยู่ในงวดที่ปิดแล้ว กรุณาติดต่อฝ่ายบุคคล',
            default => null,
        };
        if ($error) {
            return back()->withInput()->withErrors(['work_date' => $error]);
        }

        $path = $request->file('attachment')?->store('adjust-attachments', 'local');
        $reason = TimeAdjustment::CAUSES[$input['cause']].(filled($input['detail'] ?? null) ? ' — '.$input['detail'] : '');
        $created = 0;
        // จุดที่มีเวลาสแกนแล้วไม่รับ (ข้อกำหนด 5.2) — หน้าฟอร์มปิดช่องไว้แล้ว ตรวจซ้ำกันส่งตรง
        foreach (array_diff($input['points'], $this->scannedPoints($employee, $date, $points)) as $point) {
            // จุดเวลาที่มีใบรออนุมัติ/อนุมัติแล้วไม่ยื่นซ้ำ
            $exists = TimeAdjustment::where('employee_id', $employee->id)->whereDate('work_date', $date)->whereIn('status', ['pending', 'approved'])
                ->where('punch_time', $points[$point].':00')->exists();
            if (! $exists) {
                TimeAdjustment::create([
                    'employee_id' => $employee->id, 'work_date' => $date, 'punch_time' => $points[$point].':00',
                    'direction' => in_array($point, ['in', 'break_in'], true) ? 'in' : 'out',
                    'reason' => $reason, 'cause' => $input['cause'], 'attachment_path' => $path,
                ]);
                $created++;
            }
        }

        return redirect()->route('liff.time')->with('ok', $created ? "ส่งใบบันทึกเวลาแล้ว {$created} จุดเวลา รอผู้อนุมัติพิจารณา" : 'จุดเวลาที่เลือกมีเวลาสแกนหรือมีใบบันทึกเวลาอยู่แล้ว');
    }

    public function otForm(Request $request): View
    {
        $shift = $this->processor->shiftFor(LiffEmployee::of($request));

        return view('liff.time.ot', ['shiftEnd' => $shift?->end_time ? substr($shift->end_time, 0, 5) : null, 'cutoff' => self::OT_CUTOFF]);
    }

    public function otStore(Request $request): RedirectResponse
    {
        $employee = LiffEmployee::of($request);
        $input = $request->validate([
            'work_date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(30)->toDateString()],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'reason' => ['required', 'string', 'max:500'],
        ], attributes: ['work_date' => 'วันที่ทำ OT', 'start_time' => 'เวลาเริ่ม', 'end_time' => 'เวลาสิ้นสุด', 'reason' => 'งานที่ทำ']);
        $error = CarbonImmutable::parse($input['work_date'])->isToday() && now()->format('H:i') > self::OT_CUTOFF
            ? 'OT ของวันนี้ต้องยื่นก่อน '.self::OT_CUTOFF.' น. เลยเวลาแล้วให้หัวหน้างานสร้างคำขอ OT ฉุกเฉินให้'
            : $this->createOt($employee, $input, 'pending');
        if ($error) {
            return back()->withInput()->withErrors(['work_date' => $error]);
        }

        return redirect()->route('liff.time')->with('ok', 'ส่งคำขอ OT แล้ว รอหัวหน้างานอนุมัติ');
    }

    /** ตรวจกติการ่วม (งวดปิด · ช่วงซ้อน · เพดาน 36 ชม./สัปดาห์) แล้วสร้างคำขอ — คืนข้อความเมื่อสร้างไม่ได้ */
    private function createOt(Employee $employee, array $input, string $status, ?Employee $requestedBy = null, ?string $kind = null): ?string
    {
        $date = CarbonImmutable::parse($input['work_date']);
        $minutes = (int) CarbonImmutable::parse($input['start_time'])->diffInMinutes(CarbonImmutable::parse($input['end_time']));
        $open = fn () => OtRequest::where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved', 'consent']);
        $weekMinutes = (int) $open()->whereDate('work_date', '>=', $date->startOfWeek())->whereDate('work_date', '<=', $date->endOfWeek())->sum('requested_minutes');
        $shift = $this->processor->shiftFor($employee);
        $dayKind = app(WorkSchedule::class)->kind($employee, $date, $shift, Holiday::for($employee)->whereDate('date', $date)->exists());
        $shiftEnd = $dayKind === 'work' && $shift?->end_time ? substr($shift->end_time, 0, 5) : null;
        $error = match (true) {
            PayPeriod::isRangeLocked($date, $date) => 'วันที่อยู่ในงวดที่ปิดแล้ว กรุณาติดต่อฝ่ายบุคคล',
            // ข้อกำหนด 4.5: OT ของวันทำงานเริ่มหลังเวลาเลิกกะ (วันหยุดทำได้ทั้งวัน)
            $shiftEnd && $input['start_time'] < $shiftEnd => "OT ของวันทำงานต้องเริ่มตั้งแต่เวลาเลิกกะ {$shiftEnd} น. เป็นต้นไป",
            $open()->whereDate('work_date', $date)->where('start_time', '<', $input['end_time'].':00')->where('end_time', '>', $input['start_time'].':00')->exists() => 'มีคำขอ OT ช่วงเวลาซ้อนกันอยู่แล้ว',
            $weekMinutes + $minutes > self::OT_WEEK_CAP_MINUTES => 'OT รวมสัปดาห์นี้จะเกิน 36 ชั่วโมง (ขอไว้แล้ว '.round($weekMinutes / 60, 1).' ชม.)',
            default => null,
        };
        if ($error) {
            return $error;
        }

        // shortcut: อัตราตั้งต้นจากชนิดวัน (วันทำงาน 1.5 / วันหยุด 2.0) — ฝ่ายบุคคลแก้อัตราได้ที่เว็บก่อนจ่าย, ทำสูตรเต็มเมื่อเปิดใช้เงินเดือนจริง
        // บันทึกพร้อมสถานะในครั้งเดียว — สถานะ consent ไม่ส่งการ์ดรออนุมัติให้หัวหน้า
        (new OtRequest([
            'employee_id' => $employee->id, 'work_date' => $date, 'start_time' => $input['start_time'], 'end_time' => $input['end_time'],
            'rate' => $dayKind === 'work' ? 1.5 : 2.0, 'requested_minutes' => $minutes, 'reason' => $input['reason'],
            'requested_by_employee_id' => $requestedBy?->id, 'kind' => $kind,
        ]))->forceFill(['status' => $status])->save();

        return null;
    }

    /**
     * OT ฉุกเฉิน (ข้อกำหนด 4.5): หัวหน้างานสร้างคำขอของวันนี้ให้ลูกทีม แล้วพนักงานกดยินยอมก่อนเริ่มทำ
     * ฝ่ายจัดซื้อสั่ง OT ให้พนักงานขับรถได้ทุกคน — ยินยอมแล้วรอ PM ไซต์ที่สแกนครั้งสุดท้ายอนุมัติ (ผู้ใช้กำหนด 14 ธ.ค. 2569)
     */
    public function emergencyForm(Request $request): View
    {
        $boss = LiffEmployee::of($request);

        return view('liff.time.emergency', [
            'team' => $this->orderable($boss),
            'purchasing' => $boss->isPurchasing(),
            'waiting' => OtRequest::where('requested_by_employee_id', $boss->id)->where('status', 'consent')->with('employee')->get(),
        ]);
    }

    public function emergencyStore(Request $request): RedirectResponse
    {
        $boss = LiffEmployee::of($request);
        $team = $this->orderable($boss);
        $input = $request->validate([
            'employee_id' => ['required', Rule::in($team->modelKeys())],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'reason' => ['required', 'string', 'max:500'],
        ], attributes: ['employee_id' => 'พนักงาน', 'start_time' => 'เวลาเริ่ม', 'end_time' => 'เวลาสิ้นสุด', 'reason' => 'งานที่ทำ']);

        $employee = $team->find($input['employee_id']);
        // คนขับนอกสายงานที่ฝ่ายจัดซื้อสั่ง = driver_pm · ลูกทีมของตัวเองยังเป็น OT ฉุกเฉินปกติ
        $kind = $boss->isPurchasing() && $employee->isDriver() && ! in_array($employee->id, $boss->subordinateIds(), true) ? OtRequest::DRIVER_PM : null;
        $error = $this->createOt($employee, $input + ['work_date' => today()->toDateString()], 'consent', $boss, $kind);
        if ($error) {
            return back()->withInput()->withErrors(['employee_id' => $error]);
        }
        // N12 (ข้อกำหนด 4.5): พนักงานต้องกดยินยอมก่อนเริ่มทำ
        HrNotification::send($employee, 'N12', 'HR · OT ฉุกเฉิน รอคุณยินยอม',
            ($kind ? 'ฝ่ายจัดซื้อ' : 'หัวหน้างาน')."ขอให้ทำ OT วันนี้\nวันที่\t".ThaiDate::day(CarbonImmutable::today())."\nเวลา\t{$input['start_time']}–{$input['end_time']}\nผู้ขอ\t{$boss->full_name}\nกดยินยอมหรือไม่ยินยอมก่อนเริ่มทำ",
            ['เปิดคำขอ OT' => '/liff/time'], 'urgent');

        return back()->with('ok', 'สร้างคำขอ OT ฉุกเฉินแล้ว รอพนักงานกดยินยอมใน LINE');
    }

    /** พนักงานยินยอม = อนุมัติทันที (ผู้สร้างคือผู้อนุมัติ) · ไม่ยินยอม = ยกเลิก */
    public function consent(Request $request, OtRequest $ot): RedirectResponse
    {
        $employee = LiffEmployee::of($request);
        abort_unless($ot->employee_id === $employee->id && $ot->status === 'consent', 403, 'รายการนี้ไม่ได้รอคุณยินยอม');
        $agree = $request->boolean('agree');
        $toPm = $agree && $ot->kind === OtRequest::DRIVER_PM; // ยินยอมแล้วรอ PM ไซต์อนุมัติหลังสแกนออก
        $ot->forceFill($toPm ? ['status' => 'pending'] : [
            'status' => $agree ? 'approved' : 'cancelled',
            'decided_by_employee_id' => $agree ? $ot->requested_by_employee_id : $employee->id,
            'decided_at' => now(),
            'decision_note' => $agree ? null : 'พนักงานไม่ยินยอมทำ OT',
        ])->save();
        LiffRequests::afterChange($ot);

        return back()->with('ok', match (true) {
            $toPm => 'ยินยอมทำ OT แล้ว รอ PM ของไซต์ที่คุณสแกนออกครั้งสุดท้ายอนุมัติ',
            $agree => 'ยินยอมทำ OT แล้ว',
            default => 'บันทึกว่าไม่ยินยอมแล้ว',
        });
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Employee> คนที่สั่ง OT ให้ได้: ลูกทีม + พนักงานขับรถทุกคนถ้าเป็นฝ่ายจัดซื้อ */
    private function orderable(Employee $boss): \Illuminate\Database\Eloquent\Collection
    {
        $team = Employee::whereIn('id', $boss->subordinateIds())->where('status', '!=', 'resigned')->orderBy('employee_code')->get();

        return $boss->isPurchasing() ? $team->merge(Employee::drivers())->sortBy('employee_code')->values() : $team;
    }

    /**
     * ลงเวลาสำรองผ่าน LINE (ข้อกำหนด 4.4): พิกัด GPS + เวลาเซิร์ฟเวอร์ + สแกนใบหน้า ต้องอยู่ในรัศมีจุดลงเวลาที่มีสิทธิ์ — กติกาทั้งหมดอยู่ใน GpsCheckinService
     * ยังไม่เปิดสแกนใบหน้า (FaceService::enabled) = ใช้ภาพถ่ายหน้างานแบบเดิม
     */
    public function checkinForm(Request $request): View|Response
    {
        $employee = LiffEmployee::of($request);
        $locations = CheckinLocation::allowedFor($employee)->get();
        $view = view('liff.time.checkin', [
            'locations' => $locations,
            // ให้หน้าจอบอกจุดที่ใกล้ที่สุดกับระยะห่างได้ — เฉพาะจุดที่คนนี้มีสิทธิ์
            'places' => $locations->map(fn (CheckinLocation $l) => ['name' => $l->name, 'lat' => $l->latitude, 'lng' => $l->longitude, 'radius' => $l->radius_m])->values(),
            'punches' => $employee->scan_pin ? AttendancePunch::where('pin', $employee->scan_pin)->whereDate('punched_at', today())->orderBy('punched_at')->get() : collect(),
            'requireSelfie' => (bool) config('hr.gps.require_selfie'),
            'face' => FaceService::enabled(),
            'enrolled' => EmployeeFace::where('employee_id', $employee->id)->where('model', FaceService::model())->exists(),
        ]);
        if ($request->cookie(CheckIn::DEVICE_COOKIE)) {
            return $view;
        }

        // token ประจำเครื่อง (1 คน 1 เครื่อง) — cookie เดียวกับหน้าลงเวลาบนเว็บ อายุ 5 ปี ฐานข้อมูลเก็บแค่ hash
        return response($view)->withCookie(Cookie::make(CheckIn::DEVICE_COOKIE, Str::random(64), 60 * 24 * 365 * 5, secure: $request->isSecure(), httpOnly: true, sameSite: 'lax'));
    }

    public function checkinStore(Request $request, GpsCheckinService $gps): RedirectResponse
    {
        $employee = LiffEmployee::of($request);
        $input = $request->validate([
            'direction' => ['required', Rule::in(['in', 'out'])],
            'latitude' => ['required', 'numeric'], 'longitude' => ['required', 'numeric'], 'accuracy' => ['required', 'numeric'],
            'selfie' => ['nullable', 'image', 'max:6144'],
        ], ['latitude.required' => 'ยังอ่านพิกัดไม่ได้ กรุณาอนุญาตให้ใช้ตำแหน่งแล้วลองใหม่'], ['selfie' => 'ภาพถ่าย']);
        if (! $token = $request->cookie(CheckIn::DEVICE_COOKIE)) {
            return back()->withErrors(['direction' => 'เปิดหน้านี้ใหม่อีกครั้งแล้วลองใหม่']);
        }

        try {
            $punch = $gps->checkIn($employee, $gps->resolveDevice($employee, $token, $request->userAgent()), $input['direction'],
                (float) $input['latitude'], (float) $input['longitude'], (float) $input['accuracy'], $request->file('selfie'), $request->ip());
        } catch (RuntimeException $e) {
            return back()->withErrors(['direction' => $e->getMessage()]);
        }

        return back()->with('ok', 'ลงเวลา'.($input['direction'] === 'in' ? 'เข้างาน' : 'ออกงาน').' '.$punch->punched_at->format('H:i').' น. แล้ว');
    }

    /** บันทึกใบหน้าครั้งแรก: ขอความยินยอมข้อมูลชีวภาพ (PDPA ม.26) แล้วถ่ายภาพ 1 ครั้ง — เก็บเฉพาะแม่แบบ ไม่เก็บรูป */
    public function faceForm(Request $request): View
    {
        abort_unless(FaceService::enabled(), 404);

        return view('liff.time.face', ['enrolled' => EmployeeFace::where('employee_id', LiffEmployee::of($request)->id)->where('model', FaceService::model())->first()]);
    }

    public function faceStore(Request $request, FaceService $faces): RedirectResponse
    {
        abort_unless(FaceService::enabled(), 404);
        $request->validate(['consent' => ['accepted'], 'selfie' => ['required', 'image', 'max:6144']],
            ['consent.accepted' => 'ต้องกดยินยอมก่อนจึงจะบันทึกใบหน้าได้', 'selfie.required' => 'ยังไม่ได้ภาพใบหน้า เปิดกล้องแล้วลองใหม่'], ['selfie' => 'ภาพใบหน้า']);
        try {
            $faces->enroll(LiffEmployee::of($request), $request->file('selfie'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['selfie' => $e->getMessage()]);
        }

        return redirect()->route('liff.checkin')->with('ok', 'บันทึกใบหน้าแล้ว ลงเวลาสำรองได้เลย');
    }

    /** @return array<string, string> จุดสแกนของกะ: รหัสจุด => เวลา HH:MM (ไม่มีกะ = เข้า 08:00 / เลิก 17:00) */
    private function points(Employee $employee): array
    {
        return $this->processor->shiftFor($employee)?->scanPoints() ?: ['in' => '08:00', 'out' => '17:00'];
    }

    public static function pointLabel(string $point): string
    {
        return self::POINT_LABELS[$point];
    }

    /**
     * จุดสแกนของกะที่มีเวลาสแกนแล้วในวันนั้น — สแกนแต่ละครั้งนับให้จุดที่ใกล้ที่สุด ถ้าห่างไม่เกิน SCAN_TOLERANCE_MINUTES
     *
     * @param  array<string, string>  $points
     * @return list<string>
     */
    private function scannedPoints(Employee $employee, CarbonImmutable $date, array $points): array
    {
        if (! $employee->scan_pin) {
            return [];
        }
        $minutes = fn (string $time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);

        return AttendancePunch::where('pin', $employee->scan_pin)->whereDate('punched_at', $date)->get()
            ->map(function (AttendancePunch $punch) use ($points, $minutes) {
                $gaps = array_map(fn (string $time) => abs($minutes($time) - $minutes($punch->punched_at->format('H:i'))), $points);
                asort($gaps);

                return reset($gaps) <= self::SCAN_TOLERANCE_MINUTES ? key($gaps) : null;
            })->filter()->unique()->values()->all();
    }

    /** วันแรกสุดที่ยังยื่นใบบันทึกเวลาได้ = ถอยหลังไป N วันทำงานของพนักงานคนนั้น — หน้าแรกใช้นับวันที่ยังยื่นได้ด้วย */
    public static function earliestAdjustDate(Employee $employee): CarbonImmutable
    {
        $shift = app(AttendanceProcessor::class)->shiftFor($employee);
        $date = CarbonImmutable::today();
        for ($left = self::ADJUST_RETRO_WORKDAYS, $guard = 0; $left > 0 && $guard < 30; $guard++) {
            $date = $date->subDay();
            if (app(WorkSchedule::class)->kind($employee, $date, $shift, Holiday::for($employee)->whereDate('date', $date)->exists()) === 'work') {
                $left--;
            }
        }

        return $date;
    }

    /** ปุ่มยืนยันสแกนในข้อความ LINE (ข้อกำหนด 4.6) — กดครั้งเดียว ไม่ต้องเปิดฟอร์ม */
    public function answerScan(Request $request, ScanCheck $check, string $answer): RedirectResponse
    {
        $me = LiffEmployee::of($request);
        if (! $check->canBeAnsweredBy($me)) {
            return redirect()->route('liff.home')->with('ok', 'รายการนี้ตอบไปแล้ว');
        }
        $check->update(['status' => $answer, 'answered_by_employee_id' => $me->id, 'answered_at' => now()]);
        if ($check->rule === 'S2') {
            app(AttendanceProcessor::class)->processDay($check->employee, CarbonImmutable::parse($check->work_date));
        }

        return redirect()->route('liff.home')->with('ok', $check->rule === 'S5' && $answer === 'no'
            ? 'บันทึกแล้ว — ถ้าเวลาเลิก OT ไม่ถูกต้อง ยื่นใบบันทึกเวลาได้ที่เมนูแจ้งเวลา'
            : 'บันทึกคำตอบแล้ว ขอบคุณครับ');
    }
}
