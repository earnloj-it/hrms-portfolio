<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Liff\ApprovalController;
use App\Http\Controllers\Liff\NewsController;
use App\Http\Controllers\Liff\TimeController;
use App\Http\Middleware\LiffEmployee;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\HrNotification;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\LoanGuarantor;
use App\Models\OtRequest;
use App\Models\PdpaConsent;
use App\Models\TimeAdjustment;
use App\Models\WarningLetter;
use App\Services\AttendanceProcessor;
use App\Services\LateService;
use App\Services\LeaveService;
use App\Services\ScanSheet;
use App\Services\WorkSchedule;
use App\Support\Deductions;
use App\Support\HrRules;
use App\Support\LiffRequests;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * หน้าจอของพนักงานใน LINE (LIFF) — docs/liff-api.md
 *   GET  /liff            เปิดจาก LINE: LIFF SDK ขอ ID token แล้วส่งมาที่ POST /liff/session
 *   POST /liff/session    ตรวจ ID token กับ LINE → จำ userId ไว้ใน session (ไม่มีบัญชีเว็บ ไม่มีรหัสผ่าน)
 *   GET|POST /liff/link   ผูกบัญชีครั้งแรกด้วยรหัสพนักงาน + รหัส 6 หลักจาก HR
 *   GET  /liff/home       หน้าแรก: วันนี้ + เมนู 7 ช่องตามข้อกำหนด ข้อ 6.1
 *   GET  /liff/me/...     ข้อมูลของฉัน: สรุปปี · ปฏิทิน · สถิติรายเดือน · ประวัติคำขอ (ข้อกำหนด 9)
 * หน้าหลังผูกบัญชีทุกหน้าผ่าน middleware LiffEmployee; ลางาน/แจ้งเวลา/อนุมัติอยู่ใน Controllers\Liff
 * ยังไม่ตั้ง LIFF_ID / LINE_LOGIN_CHANNEL_ID = ปิดทั้งหมด (503)
 */
class LiffController
{
    private const SESSION_KEY = LiffEmployee::SESSION_KEY;

    /** เมนูตามข้อกำหนด ข้อ 6.1 — soon = ยังไม่เปิดใช้ (กดแล้วเห็นว่าจะมีอะไร เมื่อไร); approver = เห็นเฉพาะผู้อนุมัติ */
    private const MENU = [
        ['label' => 'ลางาน', 'icon' => 'leave', 'route' => 'liff.leave'],
        ['label' => 'แจ้งเวลา', 'icon' => 'time', 'route' => 'liff.time'],
        ['label' => 'ข้อมูลของฉัน', 'icon' => 'me', 'route' => 'liff.me'],
        ['label' => 'อนุมัติ', 'icon' => 'approve', 'route' => 'liff.approve', 'approver' => true],
        ['label' => 'งาน HR', 'icon' => 'approve', 'route' => 'liff.hr', 'hr' => true],
        ['label' => 'ข่าวสาร', 'icon' => 'news', 'route' => 'liff.news'],
        ['label' => 'วันหยุด', 'icon' => 'holiday', 'route' => 'liff.holidays'],
        ['label' => 'โทเคน', 'icon' => 'token', 'soon' => 'token'],
        ['label' => 'สวัสดิการ', 'icon' => 'welfare', 'route' => 'liff.welfare'],
    ];

    /** เมนูที่ต้องมีระบบหลังบ้านใหม่ทั้งชุดก่อน — ช่วงเวลาตามแผนพัฒนาในข้อกำหนด 16.4 */
    private const SOON = [
        'token' => ['title' => 'โทเคน', 'what' => 'เขียนคำขอบคุณเพื่อนร่วมงาน กระดานขอความช่วยเหลือ บทเรียนจากงาน และโทเคนสะสมของคุณ (ข้อกำหนด ข้อ 12)', 'when' => 'ข้อกำหนดให้ปิดระบบโทเคนไว้จนกว่าระบบหลักใช้งานคงที่และผู้บริหารอนุมัติเปิดใช้ ตามแผนคือตั้งแต่ ก.ย. 2570'],
    ];

    /** ปุ่มในข้อความ LINE ของ HR: บันทึกเวลาที่ผู้รับกด (ข้อกำหนด 8) แล้วไปหน้าที่ปุ่มนั้นชี้ */
    public function openNotification(Request $request, HrNotification $notification): RedirectResponse
    {
        abort_unless($notification->employee_id === LiffEmployee::of($request)->id, 404);
        $notification->clicked_at ?? $notification->update(['clicked_at' => now()]);
        $path = $notification->buttons[(int) $request->query('b')]['path'] ?? '/liff/home';

        return redirect(preg_match('#^/liff/[a-z0-9/_-]+$#', $path) ? url($path) : route('liff.home'));
    }

    public function soon(string $page): View
    {
        abort_unless(isset(self::SOON[$page]), 404);

        return view('liff.soon', ['page' => self::SOON[$page]]);
    }

    public function entry(Request $request): View|RedirectResponse
    {
        $this->abortIfClosed();
        // กลับไปได้เฉพาะหน้าใต้ /liff ของเราเอง — ไม่รับ URL ภายนอก
        $to = (string) $request->query('to');
        $next = preg_match('#^/liff/[a-z0-9/_-]+$#', $to) ? url($to) : route('liff.home');

        // ยืนยันตัวแล้วและยังไม่ครบ 10 นาที = ไปต่อทันที ไม่ต้องโหลด SDK และถาม LINE ซ้ำ
        $session = $request->session();
        if ($session->has(self::SESSION_KEY) && now()->timestamp - (int) $session->get('liff.seen_at', 0) <= LiffEmployee::IDLE_SECONDS) {
            // ลิงก์ลึกจาก LINE (ปุ่มบนการ์ด) มาเป็น ?liff.state=/n/12?b=0 — PHP เปลี่ยนจุดในชื่อเป็นขีดล่าง
            $state = (string) $request->query('liff_state');

            return redirect(preg_match('#^/[a-z0-9/_-]*(\?[a-z0-9_=&%.-]*)?$#i', $state) ? url('/liff'.$state) : $next);
        }
        $session->forget(self::SESSION_KEY);

        return view('liff.entry', ['liffId' => config('hr.liff_id'), 'next' => $next]);
    }

    /** หน้าจอปิดเองเมื่อไม่ใช้งาน 10 นาที (ข้อกำหนด 9.6) — เบราว์เซอร์พามาที่นี่ */
    public function idle(Request $request): View
    {
        $request->session()->forget(self::SESSION_KEY);

        return view('liff.idle');
    }

    public function session(Request $request): JsonResponse
    {
        $this->abortIfClosed();
        $input = $request->validate(['id_token' => ['required', 'string', 'max:4096']]);

        // LINE ตรวจลายเซ็น วันหมดอายุ และว่า token ออกให้ channel ของเรา (client_id) — เชื่อ userId จากคำตอบนี้เท่านั้น ไม่รับจากเบราว์เซอร์
        $response = Http::asForm()->timeout(10)->post('https://api.line.me/oauth2/v2.1/verify', [
            'id_token' => $input['id_token'], 'client_id' => config('hr.line_login_channel_id'),
        ]);
        $lineUserId = (string) $response->json('sub');
        abort_unless($response->ok() && preg_match('/^U[0-9a-f]{32}$/', $lineUserId), 401, 'ยืนยันตัวตนกับ LINE ไม่สำเร็จ กรุณาปิดแล้วเปิดใหม่');

        $request->session()->regenerate();
        $request->session()->put([self::SESSION_KEY => $lineUserId, 'liff.seen_at' => now()->timestamp]);

        return response()->json(['linked' => (bool) $this->employee($request)]);
    }

    public function showLink(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has(self::SESSION_KEY)) {
            return redirect()->route('liff.entry');
        }

        return $this->employee($request) ? redirect()->route('liff.home') : view('liff.link');
    }

    public function link(Request $request): RedirectResponse
    {
        $lineUserId = $request->session()->get(self::SESSION_KEY);
        if (! $lineUserId) {
            return redirect()->route('liff.entry');
        }
        $input = $request->validate([
            'employee_code' => ['required', 'string', 'max:30'],
            // ทางหลัก: ยืนยันด้วยข้อมูลตัวเอง (เลขบัตร 4 ตัวท้าย + วันเกิด) · ทางสำรอง: รหัส 6 หลักจากฝ่ายบุคคล
            'code' => ['nullable', 'required_without:id4', 'string', 'max:20'],
            'id4' => ['nullable', 'digits:4'],
            'birth_day' => ['nullable', 'required_with:id4', 'digits_between:1,4', 'numeric', 'between:1,31'],
            'birth_month' => ['nullable', 'required_with:id4', 'digits_between:1,4', 'numeric', 'between:1,12'],
            'birth_year' => ['nullable', 'required_with:id4', 'digits_between:1,4', 'numeric', 'between:2440,2580'],
        ] + self::CONSENT_RULES, attributes: ['employee_code' => 'รหัสพนักงาน', 'code' => 'รหัสยืนยัน', 'id4' => 'เลขบัตรประชาชน 4 ตัวท้าย',
            'birth_day' => 'วันเกิด', 'birth_month' => 'เดือนเกิด', 'birth_year' => 'ปีเกิด (พ.ศ.)'] + self::CONSENT_NAMES);
        $fail = fn (string $message) => back()->withInput($request->except('code', 'id4', '_token'))->withErrors(['code' => $message]);

        // เดาไม่ได้: ผิด 5 ครั้งต่อรหัสพนักงาน หรือ 10 ครั้งต่อบัญชี LINE (ไล่ลองหลายรหัสพนักงาน) พัก 15 นาที
        $limiter = 'liff-link:'.$input['employee_code'];
        $byLine = 'liff-link-line:'.$lineUserId;
        if (RateLimiter::tooManyAttempts($limiter, 5) || RateLimiter::tooManyAttempts($byLine, 10)) {
            return $fail('ใส่ข้อมูลผิดหลายครั้ง กรุณารอ 15 นาทีแล้วลองใหม่');
        }

        $employee = Employee::where('employee_code', $input['employee_code'])->first();
        $byCode = filled($input['code'] ?? null) && $employee?->line_link_code
            && now()->lte($employee->line_link_code_expires_at) && Hash::check($input['code'], $employee->line_link_code);
        // ยืนยันด้วยข้อมูลตัวเองใช้ได้เฉพาะคนที่ยังไม่เคยผูก — เปลี่ยนเครื่อง/เปลี่ยน LINE ต้องให้ฝ่ายบุคคลออกรหัส
        $bySelf = filled($input['id4'] ?? null) && $employee && ! $employee->line_user_id && $employee->birth_date
            && str_ends_with(preg_replace('/\D/', '', (string) $employee->national_id), $input['id4'])
            && $employee->birth_date->format('Y-n-j') === ($input['birth_year'] - 543).'-'.(int) $input['birth_month'].'-'.(int) $input['birth_day'];
        if (! $employee?->canUseLiff() || ! ($byCode || $bySelf)) {
            RateLimiter::hit($limiter, 900);
            RateLimiter::hit($byLine, 900);

            // ข้อความเดียวทุกกรณี — ไม่บอกว่ารหัสพนักงานมีอยู่จริงหรือไม่
            return $fail(filled($input['id4'] ?? null)
                ? 'ข้อมูลไม่ตรงกับทะเบียนพนักงาน หรือรหัสพนักงานนี้ผูก LINE ไปแล้ว กรุณาตรวจอีกครั้งหรือติดต่อฝ่ายบุคคล'
                : 'รหัสพนักงานหรือรหัสยืนยันไม่ถูกต้อง หรือรหัสหมดอายุ');
        }
        if (Employee::withTrashed()->where('line_user_id', $lineUserId)->whereKeyNot($employee->id)->exists()) {
            return $fail('บัญชี LINE นี้ผูกกับพนักงานคนอื่นแล้ว กรุณาติดต่อฝ่ายบุคคล');
        }

        // รหัสใช้ได้ครั้งเดียว
        $employee->forceFill(['line_user_id' => $lineUserId, 'line_linked_at' => now(), 'line_link_code' => null, 'line_link_code_expires_at' => null])->save();
        RateLimiter::clear($limiter);
        activity()->performedOn($employee)->log($byCode ? 'ผูกบัญชี LINE' : 'ผูกบัญชี LINE (ยืนยันด้วยเลขบัตรและวันเกิด)');
        PdpaConsent::record($employee, $lineUserId);

        return redirect()->route('liff.home');
    }

    /** ข้อกำหนด 15.2: รับทราบประกาศความเป็นส่วนตัวก่อนใช้งาน — ทั้งตอนผูกบัญชีและคนที่ผูกไว้ก่อนมีหน้านี้ (ไม่ขอยินยอมข้อมูลชีวภาพใน LIFF) */
    private const CONSENT_RULES = ['privacy' => ['accepted']];

    private const CONSENT_NAMES = ['privacy' => 'การรับทราบประกาศความเป็นส่วนตัว'];

    public function privacy(): View
    {
        return view('liff.privacy');
    }

    public function consentForm(Request $request): View|RedirectResponse
    {
        return PdpaConsent::current(LiffEmployee::of($request)) ? redirect()->route('liff.home') : view('liff.consent');
    }

    public function consent(Request $request): RedirectResponse
    {
        $request->validate(self::CONSENT_RULES, attributes: self::CONSENT_NAMES);
        PdpaConsent::record(LiffEmployee::of($request), $request->session()->get(self::SESSION_KEY));

        return redirect()->route('liff.home');
    }

    public function home(Request $request): View
    {
        $employee = LiffEmployee::of($request);
        $today = CarbonImmutable::today();
        $recent = AttendanceDay::where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $today->subDays(6))->whereDate('work_date', '<=', $today)->get();
        // ฝ่ายจัดซื้อ (สั่ง OT คนขับ) และ PM ไซต์ (อนุมัติ OT คนขับ) ใช้เมนูอนุมัติด้วย
        $isApprover = Employee::where('manager_id', $employee->id)->orWhere('director_id', $employee->id)->exists()
            || $employee->isPurchasing() || Department::where('head_employee_id', $employee->id)->exists();
        $isHr = ApprovalController::isHrHead($employee);
        $awaiting = $isApprover || $isHr ? LiffRequests::awaiting($employee) : collect();
        $count = fn (string $model) => $model::where('employee_id', $employee->id)->where('status', 'pending')->count();
        $latestNews = Announcement::visible()->orderByDesc('published_at')->first();
        $shift = app(AttendanceProcessor::class)->shiftFor($employee);
        $workday = app(WorkSchedule::class)->kind($employee, $today, $shift, Holiday::for($employee)->whereDate('date', $today)->exists()) === 'work';
        $earliest = TimeController::earliestAdjustDate($employee);
        $points = app(ScanSheet::class)->points($employee, $today);

        return view('liff.home', [
            // เวลา 4 จุดของวันนี้ · กะไม่มีพักเที่ยง = แสดงแค่ เข้า/ออก · ออกพักแล้วเลยเวลาเลิกพักยังไม่ลงกลับ = ขึ้น "ขาด" พร้อมลิงก์ใบบันทึกเวลา
            'points' => $shift?->break_end ? $points : array_intersect_key($points, ['in' => 0, 'out' => 0]),
            'otToday' => OtRequest::where('employee_id', $employee->id)->whereDate('work_date', $today)->whereIn('status', ['pending', 'consent', 'approved'])->orderBy('start_time')->get(),
            'lunchMissing' => $shift?->break_end && $points['lunch_out'] && ! $points['lunch_in'] && now()->gt($today->setTimeFromTimeString($shift->break_end)),
            'employee' => $employee->load('department', 'position'),
            'today' => $recent->first(fn (AttendanceDay $day) => $day->work_date->isSameDay($today)),
            'shiftToday' => match (true) {
                ! $workday => 'วันหยุด',
                $shift !== null => 'กะ '.substr($shift->start_time, 0, 5).'–'.substr($shift->end_time, 0, 5),
                default => null,
            },
            // นับเฉพาะวันที่ยังยื่นใบบันทึกเวลาได้ (ย้อนหลัง 2 วันทำงาน) — เก่ากว่านั้นกดไปก็ยื่นไม่ได้
            'incompleteDays' => $recent->whereIn('status', ['absent', 'incomplete'])->filter(fn (AttendanceDay $day) => $day->work_date->gte($earliest))->count(),
            // ใบลาที่ต้องมีหลักฐานแต่ยังไม่ได้แนบ: ประเภทที่บังคับแนบ (เช่น ใบที่ฝ่ายบุคคลคีย์แทน) และลากิจทุกใบ (ระเบียบ 5.4.7) — แนบได้ที่หน้าลางาน
            'needAttachment' => LeaveRequest::where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])->whereNull('attachment_path')
                ->whereYear('start_date', '>=', $today->year)->where(fn ($q) => $q->whereNotNull('leave_reason_id')->orWhereHas('leaveType', fn ($q) => $q->where('requires_attachment', true)))->get()
                ->reject(fn (LeaveRequest $leave) => $leave->isManagedElsewhere())->count(),
            'awaiting' => $awaiting->reject(fn (array $row) => $row['hr'])->count(),
            'hrAwaiting' => $awaiting->filter(fn (array $row) => $row['hr'])->count(),
            'unreadNews' => NewsController::unread($employee->id),
            'latestNews' => $latestNews,
            'latestRead' => $latestNews ? AnnouncementRead::where('announcement_id', $latestNews->id)->where('employee_id', $employee->id)->first() : null,
            'consent' => OtRequest::where('employee_id', $employee->id)->where('status', 'consent')->count(),
            'guarantee' => LoanGuarantor::where('employee_id', $employee->id)->where('status', 'waiting')->whereHas('loan', fn ($q) => $q->where('status', 'guarantors'))->count(),
            'pending' => $count(LeaveRequest::class) + $count(TimeAdjustment::class) + $count(OtRequest::class),
            'menu' => array_filter(self::MENU, fn (array $item) => ($isApprover || empty($item['approver'])) && ($isHr || empty($item['hr']))),
        ]);
    }

    public function me(Request $request, LeaveService $leave, LateService $late): View
    {
        $employee = LiffEmployee::of($request);
        $today = CarbonImmutable::today();
        $lateMinutes = $late->cycleLate($employee, ...app(HrRules::class)->cycleOf($today));
        $year = $late->yearSummary($late->yearMatrix($today->year, [$employee->id])[$employee->id] ?? []);
        $next = collect($late->thresholds())->first(fn (int $minutes) => $minutes > $year['accumulated']);
        $bonus = LiffRequests::bonusLeaveDays($employee, $today->year);

        return view('liff.me', [
            'employee' => $employee->load('department', 'position'),
            'balances' => LeaveType::where('is_active', true)->whereNull('shares_quota_with_id')->get()->sortBy->displayOrder()
                ->map(fn (LeaveType $type) => ['name' => $type->name, 'other' => $type->isOther()] + $leave->balance($employee, $type, $today->year))
                ->filter(fn (array $row) => $row['entitlement'] > 0)->values(),
            'late' => [
                'minutes' => $lateMinutes, 'grace' => (int) HrRules::value('late_grace_minutes'), 'over' => $late->excess($lateMinutes),
                'year' => $year['accumulated'], 'level' => $year['level'], 'thresholds' => $late->thresholds(), 'toNext' => $next ? $next - $year['accumulated'] : null,
            ],
            'bonus' => $bonus + [
                'tiers' => array_map(fn (int $tier) => (float) HrRules::value("bonus_leave_from_{$tier}"), [1, 2, 3]),
                'unpaidMax' => (float) HrRules::value('bonus_unpaid_personal_max'),
            ],
            // ลืมลงเวลา = ใบบันทึกเวลาสาเหตุลืมสแกน + เครื่องไม่อ่านที่คัดกรองแล้วเข้าข่าย (TimeAdjustment::countsAsForgot)
            'forgot' => ['month' => TimeAdjustment::forgotCount($employee, $today->startOfMonth()), 'year' => TimeAdjustment::forgotCount($employee, $today->startOfYear())],
            // รายการหัก: สลิปล่าสุดที่ออกแล้ว (เฉพาะฝั่งหัก ไม่แสดงเงินเดือน/รายรับ/ยอดสุทธิ) · ยังไม่มีสลิป = รายการที่ตั้งให้หัก
            'slip' => $slip = $employee->payslips()->orderByDesc('year')->orderByDesc('month')->first(),
            'deductions' => $slip ? Deductions::display($slip->lines ?? []) : [],
            // หน้า LIFF (คำสั่ง 12 ธ.ค. 2026): ภาษีขึ้นบรรทัดแรกเสมอ · กยศ./อื่นๆ รวมเป็นบรรทัดสุดท้าย · ยังไม่แสดงประกันผลงาน — หน้าจอวาด 2 บรรทัดนั้นเอง
            'deductionPlan' => collect(Deductions::state($employee))->except(['tax', 'slf', 'guarantee', 'other'])->filter(fn (array $row) => $row['enabled'])
                ->map(fn (array $row, string $kind) => ['name' => Deductions::KINDS[$kind]['label'], 'amount' => $row['amount']])->values(),
            'absentDays' => (float) AttendanceDay::where('employee_id', $employee->id)->whereYear('work_date', $today->year)->sum('absent_days'),
            'warnings' => WarningLetter::where('employee_id', $employee->id)->where('year', $today->year)->where('status', 'issued')->get(),
            'days' => AttendanceDay::where('employee_id', $employee->id)
                ->whereDate('work_date', '>=', $today->subDays(6))->whereDate('work_date', '<=', $today)->orderByDesc('work_date')->get(),
        ]);
    }

    /** ปฏิทินเวลาทำงานรายเดือน (ข้อกำหนด 9.2) — กดวันเพื่อดูเวลาสแกนจริงและคำขอที่ครอบคลุมวันนั้น */
    /** ปฏิทินวันหยุดของปฏิทินที่พนักงานคนนี้ใช้ (สำนักงาน/ไซต์งาน) — เปิดมาที่ปีและเดือนของวันหยุดถัดไป */
    public function holidays(Request $request): View
    {
        $employee = LiffEmployee::of($request);
        $today = CarbonImmutable::today();
        $mine = fn () => Holiday::for($employee)->orderBy('date');
        $coming = $mine()->whereDate('date', '>=', $today)->limit(15)->get();

        // วันหยุดถัดไป: วันที่ติดกันและชื่อเดียวกันรวมเป็นช่วงเดียว เช่น สงกรานต์ 13–17 เม.ย.
        $next = null;
        if ($first = $coming->first()) {
            $last = $first;
            foreach ($coming->skip(1) as $holiday) {
                if ($holiday->name !== $first->name || ! $holiday->date->isSameDay($last->date->copy()->addDay())) {
                    break;
                }
                $last = $holiday;
            }
            $days = (int) $first->date->diffInDays($last->date) + 1;
            $next = ['name' => $first->name, 'from' => $first->date, 'to' => $last->date, 'days' => $days, 'in' => (int) $today->diffInDays($first->date)];
        }

        $year = (int) $request->query('year') ?: ($first?->date->year ?? $today->year);
        $has = fn (int $y) => $mine()->whereYear('date', $y)->exists();
        $month = (int) $request->query('month') ?: ($first?->date->year === $year ? $first->date->month : ($today->year === $year ? $today->month : 1));

        return view('liff.holidays', [
            'year' => $year, 'month' => min(12, max(1, $month)), 'next' => $next,
            'holidays' => $mine()->whereYear('date', $year)->get(),
            'hasPrev' => $has($year - 1), 'hasNext' => $has($year + 1),
            'calendar' => Holiday::CALENDARS[$employee->holiday_calendar] ?? null,
        ]);
    }

    public function calendar(Request $request): View
    {
        $employee = LiffEmployee::of($request);
        $month = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', (string) $request->query('month')), null, false) ?? CarbonImmutable::today()->startOfMonth();
        $picked = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('day')), null, false);

        $detail = null;
        if ($picked) {
            $detail = [
                'date' => $picked,
                'punches' => $employee->scan_pin ? AttendancePunch::where('pin', $employee->scan_pin)->whereDate('punched_at', $picked)->orderBy('punched_at')->get() : collect(),
                'leaves' => LeaveRequest::with('leaveType')->where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])
                    ->whereDate('start_date', '<=', $picked)->whereDate('end_date', '>=', $picked)->get(),
                'adjustments' => TimeAdjustment::where('employee_id', $employee->id)->whereDate('work_date', $picked)->orderBy('punch_time')->get(),
                'ots' => OtRequest::where('employee_id', $employee->id)->whereDate('work_date', $picked)->get(),
            ];
        }

        return view('liff.calendar', [
            'month' => $month, 'detail' => $detail,
            'days' => AttendanceDay::where('employee_id', $employee->id)
                ->whereDate('work_date', '>=', $month)->whereDate('work_date', '<=', $month->endOfMonth())->get()
                ->keyBy(fn (AttendanceDay $day) => $day->work_date->toDateString()),
        ]);
    }

    /** ตารางสถิติรายเดือนของปี (ข้อกำหนด 9.3 ตารางท้ายข้อ) */
    public function stats(Request $request): View
    {
        $employee = LiffEmployee::of($request);
        $year = (int) $request->query('year') ?: now()->year;
        $rows = AttendanceDay::where('employee_id', $employee->id)->whereYear('work_date', $year)->get()
            ->groupBy(fn (AttendanceDay $day) => $day->work_date->month)
            ->map(fn ($days) => [
                'work' => $days->where('day_type', 'workday')->count(),
                'present' => $days->whereIn('status', ['present', 'late'])->count(),
                'lateTimes' => $days->where('late_minutes', '>', 0)->count(),
                'lateMinutes' => (int) $days->sum('late_minutes'),
                'leave' => (float) $days->sum('leave_days'),
                'absent' => (float) $days->sum('absent_days'),
                'ot' => (int) $days->sum('ot_minutes'),
            ])->sortKeys();

        return view('liff.stats', ['year' => $year, 'rows' => $rows, 'years' => AttendanceDay::where('employee_id', $employee->id)
            ->selectRaw('distinct '.(config('database.default') === 'sqlite' ? "cast(strftime('%Y', work_date) as integer)" : 'year(work_date)').' as y')->orderByDesc('y')->pluck('y')]);
    }

    /** ประวัติคำขอและใบเตือน (ข้อกำหนด 9.5) */
    public function history(Request $request): View
    {
        $employee = LiffEmployee::of($request);
        $since = today()->subYear();
        $mine = fn (string $model, string $column) => $model::where('employee_id', $employee->id)->whereDate($column, '>=', $since)->orderByDesc($column);

        return view('liff.history', [
            'leaves' => $mine(LeaveRequest::class, 'start_date')->with('leaveType', 'decider', 'deciderEmployee')->get(),
            'adjustments' => $mine(TimeAdjustment::class, 'work_date')->with('decider', 'deciderEmployee')->get(),
            'ots' => $mine(OtRequest::class, 'work_date')->with('decider', 'deciderEmployee')->get(),
            'warnings' => WarningLetter::where('employee_id', $employee->id)->where('status', 'issued')->orderByDesc('issued_date')->get(),
        ]);
    }

    /** พนักงานที่ผูกกับ LINE ของ session นี้ — null ถ้ายังไม่ผูกหรือพ้นสภาพแล้ว */
    private function employee(Request $request): ?Employee
    {
        $employee = Employee::where('line_user_id', $request->session()->get(self::SESSION_KEY))->first();

        return $employee?->canUseLiff() ? $employee : null;
    }

    private function abortIfClosed(): void
    {
        abort_if(! config('hr.liff_id') || ! config('hr.line_login_channel_id'), 503, 'ยังไม่เปิดใช้งาน LIFF');
    }
}
