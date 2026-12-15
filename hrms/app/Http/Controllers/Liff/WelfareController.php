<?php

namespace App\Http\Controllers\Liff;

use App\Http\Middleware\LiffEmployee;
use App\Models\Employee;
use App\Models\LoanGuarantor;
use App\Models\LoanRequest;
use App\Support\WelfareLoan;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * เมนู "สวัสดิการ" (ข้อกำหนด 19): ตรวจสิทธิ์/วงเงิน · ยื่นคำขอกู้พร้อมผู้ค้ำ 2 คน · ผู้ค้ำตอบรับ — เห็นเฉพาะวงเงิน ไม่แสดงเงินเดือน
 * รอบแรกจบที่ "รอพิจารณา" — ขั้นอนุมัติ เอกสาร/OCR สัญญา และบัญชีเงินกู้ทำรอบถัดไป
 */
class WelfareController
{
    public function index(Request $request): View
    {
        $employee = LiffEmployee::of($request);

        return view('liff.welfare', WelfareLoan::check($employee, CarbonImmutable::today()) + [
            'loan' => LoanRequest::open()->with('guarantors.employee')->where('employee_id', $employee->id)->latest('id')->first(),
            'asked' => LoanGuarantor::with('loan.employee')->where('employee_id', $employee->id)->where('status', 'waiting')
                ->whereHas('loan', fn ($q) => $q->where('status', 'guarantors'))->get(),
            'people' => Employee::where('status', '!=', 'resigned')->whereKeyNot($employee->id)->orderBy('employee_code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = LiffEmployee::of($request);
        $today = CarbonImmutable::today();
        $check = WelfareLoan::check($employee, $today);
        abort_if($check['blocks'] !== [], 403);
        $types = collect($check['types'])->filter(fn (array $type) => $type['max'])->keyBy('code');

        $input = $request->validate([
            'type' => ['required', Rule::in($types->keys())],
            'purpose' => ['required', 'string', 'max:500'],
            'amount' => ['required', 'numeric', 'min:100', 'max:'.($types[$request->input('type')]['max'] ?? 0)],
            'installments' => ['required', 'integer', 'min:1', 'max:'.($types[$request->input('type')]['installments'] ?? 0)],
            'guarantors' => ['required', 'array', 'size:2'],
            'guarantors.*' => ['required', 'distinct', Rule::exists('employees', 'id')],
            'declare' => ['accepted'],
        ], attributes: ['type' => 'ประเภทเงินกู้', 'purpose' => 'วัตถุประสงค์', 'amount' => 'จำนวนเงิน', 'installments' => 'จำนวนงวด',
            'guarantors' => 'ผู้ค้ำประกัน', 'guarantors.*' => 'ผู้ค้ำประกัน', 'declare' => 'คำรับรองของผู้กู้']);
        $this->assertGuarantors(Employee::findMany($input['guarantors']), $employee, $today);

        DB::transaction(function () use ($employee, $input) {
            $loan = LoanRequest::create(['employee_id' => $employee->id, 'declared_at' => now()] + collect($input)->only('type', 'purpose', 'amount', 'installments')->all());
            foreach ($input['guarantors'] as $id) {
                $loan->guarantors()->create(['employee_id' => $id]);
            }
        });

        return redirect()->route('liff.welfare')->with('ok', 'ส่งคำขอกู้แล้ว รอผู้ค้ำประกันยืนยันใน LINE');
    }

    /** ผู้ค้ำยินยอม (รับรองว่าไม่ใช่คู่สมรสของผู้กู้) หรือปฏิเสธ — ครบ 2 คน = รอพิจารณา */
    public function respond(Request $request, LoanGuarantor $guarantor): RedirectResponse
    {
        abort_unless($guarantor->employee_id === LiffEmployee::of($request)->id && $guarantor->status === 'waiting' && $guarantor->loan->status === 'guarantors', 403);
        $agree = $request->boolean('agree');
        if ($agree) {
            $request->validate(['not_spouse' => ['accepted']], attributes: ['not_spouse' => 'คำรับรองว่าไม่ใช่คู่สมรสของผู้กู้']);
        }
        $guarantor->update(['status' => $agree ? 'accepted' : 'declined', 'responded_at' => now()]);
        if ($guarantor->loan->guarantors()->where('status', 'accepted')->count() === 2) {
            $guarantor->loan->update(['status' => 'pending']);
        }

        return back()->with('ok', $agree ? 'ยืนยันการค้ำประกันแล้ว' : 'ปฏิเสธการค้ำประกันแล้ว');
    }

    /** ผู้ค้ำปฏิเสธ → ผู้กู้เลือกคนใหม่แทนได้ (ข้อกำหนด 19.3 ข้อ 5) */
    public function replace(Request $request, LoanGuarantor $guarantor): RedirectResponse
    {
        $employee = LiffEmployee::of($request);
        abort_unless($guarantor->loan->employee_id === $employee->id && $guarantor->status === 'declined' && $guarantor->loan->status === 'guarantors', 403);
        $id = $request->validate(['employee_id' => ['required', Rule::exists('employees', 'id'),
            Rule::notIn($guarantor->loan->guarantors()->pluck('employee_id'))]], attributes: ['employee_id' => 'ผู้ค้ำประกัน'])['employee_id'];
        $this->assertGuarantors(Employee::findMany([$id]), $employee, CarbonImmutable::today());
        $guarantor->update(['employee_id' => $id, 'status' => 'waiting', 'responded_at' => null]);

        return back()->with('ok', 'เปลี่ยนผู้ค้ำประกันแล้ว');
    }

    public function cancel(Request $request, LoanRequest $loan): RedirectResponse
    {
        abort_unless($loan->employee_id === LiffEmployee::of($request)->id && in_array($loan->status, LoanRequest::OPEN, true), 403);
        $loan->update(['status' => 'cancelled']);

        return back()->with('ok', 'ยกเลิกคำขอกู้แล้ว');
    }

    /** ผู้กู้เห็นแค่ว่าผ่านหรือไม่ผ่าน ไม่เห็นเหตุผล — เป็นข้อมูลของผู้ค้ำ (ข้อกำหนด 19.2) */
    private function assertGuarantors($guarantors, Employee $borrower, CarbonImmutable $today): void
    {
        $failed = $guarantors->reject(fn (Employee $g) => WelfareLoan::guarantorOk($g, $borrower, $today));
        if ($failed->isNotEmpty()) {
            throw ValidationException::withMessages(['guarantors' => 'ผู้ค้ำประกันที่เลือกไม่ผ่านคุณสมบัติ: '.$failed->pluck('full_name')->join(', ').' — กรุณาเลือกคนอื่น']);
        }
    }
}
