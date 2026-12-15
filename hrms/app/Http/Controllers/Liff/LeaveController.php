<?php

namespace App\Http\Controllers\Liff;

use App\Http\Middleware\LiffEmployee;
use App\Models\Employee;
use App\Models\EmployeeForm;
use App\Models\LeaveReason;
use App\Models\LeaveRelative;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\DocumentCheck;
use App\Services\LeaveService;
use App\Support\HrRules;
use App\Support\LiffRequests;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** เมนู "ลางาน" (ข้อกำหนด 6.2–6.4): ยื่น · ติดตาม · ยกเลิก · แนบหลักฐานภายหลัง */
class LeaveController
{
    private const EXTRA_RULES = [
        'reason' => ['nullable', 'string', 'max:1000'],
        'attachment' => ['nullable', 'file', 'max:4096', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
    ];

    private const EXTRA_NAMES = ['reason' => 'เหตุผล', 'attachment' => 'หลักฐาน'];

    /** ค่าของฟอร์มหน้าแรกที่พาไปหน้าสรุป/ปุ่มแก้ไข */
    public const QUERY = ['leave_type_id', 'leave_reason_id', 'leave_relative_id', 'relative_person', 'start_date', 'end_date', 'day_part', 'hours', 'reason'];

    public function __construct(private LeaveService $leave) {}

    public function index(Request $request): View
    {
        $employee = LiffEmployee::of($request);

        return view('liff.leave.index', [
            'requests' => LeaveRequest::with(['leaveType', 'substitute'])->where('employee_id', $employee->id)
                ->whereYear('start_date', '>=', now()->year)->orderByDesc('start_date')->get(),
        ]);
    }

    /** ขั้น 1 เลือกประเภท/วัน → ขั้น 2 (มี start_date ใน query) แสดงผลตรวจกฎ + สิทธิก่อน/หลัง ให้ยืนยันส่ง */
    public function create(Request $request): View
    {
        $employee = LiffEmployee::of($request);
        $year = now()->year;
        $types = LeaveType::where('is_active', true)->get()->sortBy->displayOrder()   // ประเภทเดียวกันอยู่ติดกัน · ลาอื่นๆ ล่างสุด
            ->map(fn (LeaveType $type) => ['type' => $type, 'balance' => $this->leave->balance($employee, $type, $year)])
            ->filter(fn (array $row) => $row['balance']['entitlement'] === null || $row['balance']['entitlement'] > 0)
            // ลาไม่รับค่าจ้างไม่ขึ้นให้เลือกจนกว่าสิทธิลากิจและลาพักร้อนจะหมด (คำสั่ง 12 ธ.ค. 2026)
            ->reject(fn (array $row) => $this->leave->mustUseFirst($employee, $row['type'], $year)->isNotEmpty())->values();

        $preview = null;
        if (! $request->query()) {
            session()->forget('liff.leave_file'); // เปิดฟอร์มใหม่จากเมนู = ใบใหม่ · กด "แก้ไข" (มี query) ไฟล์เดิมยังอยู่
        }
        if ($request->filled('start_date')) {
            $input = $this->input($request);
            $detail = $request->validate(['reason' => self::EXTRA_RULES['reason']], attributes: self::EXTRA_NAMES)['reason'] ?? null;
            $type = LeaveType::findOrFail($input['leave_type_id']);
            [$start, $end] = [CarbonImmutable::parse($input['start_date']), CarbonImmutable::parse($input['end_date'])];
            $days = $this->leave->countDays($employee, $start, $end, $input['day_part'], $type, (int) ($input['hours'] ?? 0));
            $bonus = LiffRequests::bonusLeaveDays($employee, $start->year);
            [$reason, $relative, $reasonErrors, $person] = $this->reasonCheck($employee, $type, $input, $days);
            $preview = $input + [
                'type' => $type, 'days' => $days, 'reason' => $reason, 'relative' => $relative, 'person' => $person, 'detail' => $detail,
                'file' => session('liff.leave_file'),
                'errors' => [...$reasonErrors, ...($type->requires_attachment && ! session('liff.leave_file') ? ['ประเภทการลานี้ต้องแนบหลักฐานตอนยื่น'] : []), ...$this->leave->validate($employee, $type, $start, $end, $input['day_part'], hours: (int) ($input['hours'] ?? 0))],
                'team' => $this->substitutes($employee, $type),
                'balance' => $this->leave->balance($employee, $type, $start->year),
                'bonusDays' => $bonus['leave'] + ($type->counts_for_bonus ? $days : 0),
                'bonusLimit' => (float) HrRules::value('bonus_leave_from_1'),
            ];
        }

        return view('liff.leave.create', ['types' => $types, 'preview' => $preview, 'dayParts' => LeaveRequest::DAY_PARTS,
            'perDay' => (int) HrRules::value('pay_hours_per_day'),
            // ประเภทการลา => สาเหตุและผู้เกี่ยวข้องที่เลือกคู่ได้ ให้หน้าจอเติม Drop-down ตามประเภทที่เลือก
            'reasonLists' => $preview ? [] : $types->mapWithKeys(fn (array $row) => [$row['type']->id => $this->reasons($row['type'])->map(fn (LeaveReason $reason) => [
                'id' => $reason->id, 'name' => $reason->name, 'file' => $reason->requires_attachment, 'relatives' => $reason->relatives->map->only(['id', 'code', 'name'])->values(),
            ])])->filter->isNotEmpty(),
            // รหัสผู้เกี่ยวข้อง => ชื่อจริงจากประวัติครอบครัว (ช่องที่ 3 "ชื่อ")
            'family' => $preview ? [] : EmployeeForm::familyNames($employee)]);
    }

    /** หน้าแรกส่งแบบ POST เพราะมีไฟล์แนบ: เก็บไฟล์ไว้ใน session แล้วไปหน้าสรุปแบบ GET (ย้อนกลับ/รีเฟรช/แก้ไขได้ไม่ต้องแนบใหม่) */
    public function check(Request $request): RedirectResponse
    {
        $request->validate(['attachment' => self::EXTRA_RULES['attachment']], attributes: self::EXTRA_NAMES);
        // shortcut: ไฟล์ของใบที่ไม่ได้กดยืนยันค้างอยู่ใน storage — ถ้าเยอะค่อยทำงานลบไฟล์ที่ไม่มีใบลาอ้างถึง
        if ($file = $request->file('attachment')) {
            $path = $file->store('leave-attachments', 'local');
            // ไฟล์ของประเภท/สาเหตุที่บังคับแนบ: ให้ Gemini ดูว่าเป็นเอกสารที่เกี่ยวข้องจริง — มั่นใจว่าไม่ใช่ = ไม่รับไฟล์
            $expected = $this->expectedDocument($request);
            $result = $expected && DocumentCheck::enabled() ? app(DocumentCheck::class)->check($path, $expected) : null;
            if ($result === 'mismatch') {
                Storage::disk('local')->delete($path);
                session()->forget('liff.leave_file');

                return redirect()->route('liff.leave.new', array_filter($request->only(self::QUERY), fn ($v) => $v !== null && $v !== ''))
                    ->withErrors(['attachment' => "ไฟล์ที่แนบไม่ใช่{$expected} กรุณาแนบเอกสารที่ถูกต้อง ถ้าเป็นเอกสารจริงให้ถ่ายใหม่ให้เห็นชัดทั้งแผ่น"]);
            }
            session(['liff.leave_file' => ['path' => $path, 'name' => $file->getClientOriginalName(), 'check' => $result]]);
        }

        return redirect()->route('liff.leave.new', array_filter($request->only(self::QUERY), fn ($v) => $v !== null && $v !== ''));
    }

    /** เอกสารที่ต้องการของใบลานี้ (ไว้บอก DocumentCheck) — null = ประเภท/สาเหตุนี้ไม่บังคับแนบ ไม่ต้องตรวจ */
    private function expectedDocument(Request $request): ?string
    {
        $type = LeaveType::find($request->input('leave_type_id'));
        $reason = LeaveReason::find($request->input('leave_reason_id'));

        return match (true) {
            (bool) $reason?->requires_attachment => $reason->evidence ?: "เอกสารประกอบเรื่อง{$reason->name}",
            (bool) $type?->requires_attachment => in_array($type->code, config('hr.sick_leave_codes'), true) ? 'ใบรับรองแพทย์' : "เอกสารประกอบการ{$type->name}",
            default => null,
        };
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = LiffEmployee::of($request);
        $input = $this->input($request) + $request->validate(self::EXTRA_RULES, attributes: self::EXTRA_NAMES);
        $file = $request->file('attachment')?->store('leave-attachments', 'local') ?? session('liff.leave_file.path');
        $type = LeaveType::findOrFail($input['leave_type_id']);
        [$start, $end] = [CarbonImmutable::parse($input['start_date']), CarbonImmutable::parse($input['end_date'])];
        $hours = (int) ($input['hours'] ?? 0);
        $team = $this->substitutes($employee, $type);
        $request->validate(['substitute_employee_id' => [$team->isEmpty() ? 'prohibited' : 'required', Rule::in($team->modelKeys())]],
            attributes: ['substitute_employee_id' => 'ผู้ปฏิบัติงานแทน']);

        // ตรวจกฎซ้ำตอนบันทึก — หน้าสรุปอาจค้างไว้นานจนสิทธิ/วันเปลี่ยน
        $days = $this->leave->countDays($employee, $start, $end, $input['day_part'], $type, $hours);
        [$reason, $relative, $errors, $person] = $this->reasonCheck($employee, $type, $input, $days, (bool) $file);
        $errors = [...$errors, ...$this->leave->validate($employee, $type, $start, $end, $input['day_part'], hours: $hours)];
        if ($type->requires_attachment && ! $file) {
            $errors[] = 'ประเภทการลานี้ต้องแนบหลักฐาน';
        }
        if ($errors) {
            return back()->withErrors(['leave' => $errors]);
        }

        LeaveRequest::create([
            'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => $start, 'end_date' => $end,
            'day_part' => $input['day_part'], 'days' => $days,
            'substitute_employee_id' => $request->input('substitute_employee_id'),
            // ลากิจ: สาเหตุมาจาก Drop-down + รายละเอียดที่พิมพ์เพิ่ม เก็บเป็นข้อความเดียวให้ทุกหน้าที่แสดงเหตุผลใช้ได้เลย
            'leave_reason_id' => $reason?->id, 'leave_relative_id' => $relative?->id,
            'reason' => implode(' — ', array_filter([$reason ? "{$reason->name} · {$relative->name}".($person ? " ({$person})" : '') : null, $input['reason'] ?? null])) ?: null,
            'attachment_path' => $file,
            'attachment_check' => $request->file('attachment') ? null : session('liff.leave_file.check'),
        ]);
        session()->forget('liff.leave_file');

        return redirect()->route('liff.leave')->with('ok', 'ส่งใบลาแล้ว รอผู้อนุมัติพิจารณา');
    }

    /** แนบหลักฐานภายหลัง — เฉพาะใบของตัวเองที่ยังไม่ถูกปฏิเสธ/ยกเลิก */
    public function attach(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($leave->employee_id === LiffEmployee::of($request)->id && in_array($leave->status, ['pending', 'approved'], true) && ! $leave->isManagedElsewhere(), 403);
        $request->validate(['attachment' => ['required', 'file', 'max:4096', 'mimes:jpg,jpeg,png,webp,heic,pdf']], attributes: ['attachment' => 'หลักฐาน']);
        $leave->forceFill(['attachment_path' => $request->file('attachment')->store('leave-attachments', 'local')])->save();

        return back()->with('ok', 'แนบหลักฐานแล้ว');
    }

    /** ผู้ปฏิบัติงานแทน = เพื่อนร่วมทีมที่มีหัวหน้าคนเดียวกัน เฉพาะลากิจ/พักร้อน (ข้อกำหนด 6.2 ข้อ 4) */
    private function substitutes(Employee $employee, LeaveType $type): Collection
    {
        if (! $employee->manager_id || ! in_array($type->code, config('hr.substitute_leave_codes'), true)) {
            return new Collection;
        }

        return Employee::where('manager_id', $employee->manager_id)->whereKeyNot($employee->id)
            ->where('status', '!=', 'resigned')->orderBy('employee_code')->get();
    }

    /** สาเหตุที่เลือกได้ของประเภทการลานี้ พร้อมผู้เกี่ยวข้องที่เป็นคู่กันได้ (ข้อกำหนด 3.5) — ประเภทอื่นนอกจากลากิจ/ลากิจฉุกเฉินได้ชุดว่าง */
    private function reasons(LeaveType $type): Collection
    {
        $prefix = config('hr.reason_leave_codes')[$type->code] ?? null;
        $live = fn ($query) => $query->where('is_active', true)->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', today()))->orderBy('code');

        return $prefix ? $live(LeaveReason::where('code', 'like', $prefix.'%'))->with(['relatives' => $live])->get() : new Collection;
    }

    /**
     * กฎ V1 + V5 (ข้อกำหนด 6.3): ต้องเลือกสาเหตุกับผู้เกี่ยวข้องที่เป็นคู่กันได้ และไม่เกินจำนวนวันต่อครั้งของสาเหตุ
     * ผู้เกี่ยวข้องที่มีชื่อในประวัติครอบครัว (แบบฟอร์มประวัติ 3.7) ต้องเลือกชื่อคนนั้น เช่น งานศพบิดา → ชื่อบิดา
     * ยังไม่มีชื่อในประวัติ → ยื่นได้ (ลาฉุกเฉินไม่ควรติดเรื่องเอกสาร) หน้าจอบอกให้ไปเพิ่มชื่อ
     *
     * @return array{?LeaveReason, ?LeaveRelative, list<string>, ?string}
     */
    private function reasonCheck(Employee $employee, LeaveType $type, array $input, float $days, ?bool $hasFile = null): array
    {
        $reasons = $this->reasons($type);
        if ($reasons->isEmpty()) {
            return [null, null, [], null];   // ประเภทที่ไม่ใช้ Drop-down หรือยังไม่ได้ตั้งรายการสาเหตุ
        }
        $reason = $reasons->find($input['leave_reason_id'] ?? null);
        $relative = $reason?->relatives->find($input['leave_relative_id'] ?? null);
        if (! $relative) {
            return [$reason, null, ['กรุณาเลือกสาเหตุและผู้เกี่ยวข้องจากรายการ — เหตุที่ไม่อยู่ในรายการให้ใช้ลาพักร้อน'], null];
        }
        $names = EmployeeForm::familyNames($employee)[$relative->code] ?? [];
        $person = in_array($input['relative_person'] ?? null, $names, true) ? $input['relative_person'] : null;

        // เพดานของประเภทการลาที่เข้มเท่ากันหรือกว่า LeaveService แจ้งเองอยู่แล้ว — ไม่แจ้งซ้ำ
        $over = $reason->max_days && $days > $reason->max_days && ! ($type->max_consecutive_days && $type->max_consecutive_days <= $reason->max_days);

        return [$reason, $relative, array_values(array_filter([
            $names && ! $person ? "กรุณาเลือกชื่อ{$relative->name}จากประวัติครอบครัว" : null,
            $over ? "สาเหตุนี้ลาได้ไม่เกินครั้งละ {$reason->max_days} วัน" : null,
            $reason->requires_attachment && ! ($hasFile ?? session('liff.leave_file')) ? 'สาเหตุนี้ต้องแนบหลักฐานตอนยื่น' : null,
        ])), $person];
    }

    private function input(Request $request): array
    {
        return $request->validate([
            'leave_type_id' => ['required', Rule::exists('leave_types', 'id')->where('is_active', true)],
            'day_part' => ['required', Rule::in(array_keys(LeaveRequest::DAY_PARTS))],
            'hours' => ['nullable', 'required_if:day_part,hour', 'integer', 'min:1', 'max:23'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date'],
            'leave_reason_id' => ['nullable', 'integer'],
            'leave_relative_id' => ['nullable', 'integer'],
            'relative_person' => ['nullable', 'string', 'max:255'],
        ], attributes: ['leave_type_id' => 'ประเภทการลา', 'day_part' => 'ช่วงเวลา', 'hours' => 'จำนวนชั่วโมง', 'start_date' => 'วันที่เริ่ม', 'end_date' => 'วันที่สิ้นสุด']);
    }
}
