<?php

namespace App\Http\Controllers\Liff;

use App\Http\Middleware\LiffEmployee;
use App\Models\Employee;
use App\Models\EmployeeForm;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * แบบฟอร์มที่พนักงานกรอกทีละหมวดใน LINE แล้ว HR ตรวจ (EmployeeForm) — form มาจาก route defaults (routes/liff.php)
 *   /liff/me/profile  แบบฟอร์มประวัติ (ข้อกำหนด 3.7) — ส่งทีละหมวด ข้อมูลจาก LegacyHR เป็นค่าตั้งต้น
 *   /liff/tax         ลดหย่อนภาษีปีนี้ (ข้อกำหนด 17) — บันทึกทีละหมวด แล้วกดยืนยันทั้งปี ข้อมูลปีก่อนเป็นค่าตั้งต้น ปีที่ผ่านไปแล้วแก้ไม่ได้
 */
class FormController
{
    public function index(Request $request): View
    {
        $form = $request->route('form');
        $employee = LiffEmployee::of($request);
        $year = $this->year($form);
        $rows = $this->rows($employee, $form, $year);
        if ($form === 'tax' && $rows->isEmpty()) {
            $this->copyLastYear($employee, $year);
            $rows = $this->rows($employee, $form, $year);
        }

        return view('liff.forms.index', [
            'form' => $form, 'year' => $year, 'rows' => $rows, 'sections' => EmployeeForm::FORMS[$form],
            // ข้อ 17.1: ยังไม่เคยยืนยันปีนี้ หรือแก้หมวดใดหลังยืนยัน → ต้องกดยืนยันอีกครั้ง
            'needsConfirm' => $form === 'tax' && (! $rows->has('personal') || $rows->contains(fn (EmployeeForm $row) => in_array($row->status, ['draft', 'returned'], true))),
        ]);
    }

    public function edit(Request $request, string $section): View
    {
        $form = $request->route('form');
        $employee = LiffEmployee::of($request);
        $row = $this->rows($employee, $form, $this->year($form))->get($section);

        return view('liff.forms.edit', [
            'form' => $form, 'section' => $section, 'def' => EmployeeForm::FORMS[$form][$section], 'row' => $row,
            'data' => $row?->data ?? $this->defaults($employee, $form, $section),
            // ข้อ 17.3: ชื่อคู่สมรส บุตร บิดามารดาดึงจากข้อมูลครอบครัวตาม 3.7
            'family' => $form === 'tax' ? collect($this->rows($employee, 'profile', 0)->get('family')?->data)->pluck('name')->filter()->values() : collect(),
        ]);
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        $form = $request->route('form');
        $employee = LiffEmployee::of($request);
        $def = EmployeeForm::FORMS[$form][$section];
        $fields = array_keys($def['fields']);
        $input = $request->validate([
            'data' => ['array', 'max:'.($def['rows'] ?? 1)],
            'data.*' => ['array:'.implode(',', $fields)],
            'data.*.*' => ['nullable', 'string', 'max:255'],
            'attachment' => ['nullable', 'file', 'max:4096', 'mimes:jpg,jpeg,png,webp,heic,pdf'],
            'submit' => ['nullable', 'boolean'],
        ], attributes: ['attachment' => 'หลักฐาน']);

        $data = collect($input['data'] ?? [])->map(fn (array $row) => array_map('trim', array_filter($row, fn ($v) => $v !== null && trim($v) !== '')))->filter()->values()->all();
        $submit = $form === 'profile' && ($input['submit'] ?? false);
        if ($submit && ! $data) {
            return back()->withErrors(['data' => 'กรอกข้อมูลอย่างน้อย 1 ช่องก่อนส่ง']);
        }
        // ข้อ 3.7: บิดา มารดา คู่สมรส อย่างละ 1 คนในช่วงเวลาเดียวกัน
        foreach ($form === 'profile' && $section === 'family' ? ['P02', 'P03', 'P04'] : [] as $code) {
            if (collect($data)->where('relation', $code)->count() > 1) {
                return back()->withInput()->withErrors(['data' => 'ระบุ'.EmployeeForm::FAMILY_RELATIONS[$code].'ได้ 1 คน']);
            }
        }

        $row = EmployeeForm::firstOrNew(['employee_id' => $employee->id, 'form' => $form, 'year' => $this->year($form), 'section' => $section]);
        $row->fill([
            'data' => $data,
            'status' => $submit ? 'submitted' : 'draft', // แก้หมวดที่ตรวจแล้ว = คำขอแก้ไข ค่าที่ตรวจแล้วยังอยู่ใน verified_data ให้ HR เทียบ
            'submitted_at' => $submit ? now() : $row->submitted_at,
            'attachment_path' => $request->file('attachment')?->store('employee-forms', 'local') ?? $row->attachment_path,
        ])->save();

        return redirect()->route($form === 'tax' ? 'liff.tax' : 'liff.profile')->with('ok', $submit ? 'ส่งให้ฝ่ายบุคคลตรวจแล้ว' : 'บันทึกแล้ว');
    }

    /** ยืนยันข้อมูลลดหย่อนทั้งปี (ข้อ 17.1 ต้องกดยืนยันใหม่ทุกปี) พร้อมยืนยันข้อมูลประวัติ (ข้อ 3.7) */
    public function confirmTax(Request $request): RedirectResponse
    {
        $employee = LiffEmployee::of($request);
        $year = $this->year('tax');
        EmployeeForm::firstOrCreate(['employee_id' => $employee->id, 'form' => 'tax', 'year' => $year, 'section' => 'personal'], ['data' => []]);
        EmployeeForm::where(['employee_id' => $employee->id, 'form' => 'tax', 'year' => $year])->whereIn('status', ['draft', 'returned'])
            ->get()->each->update(['status' => 'submitted', 'submitted_at' => now()]);
        // ข้อ 3.7: รอบเดียวกันนี้พนักงานยืนยันว่าข้อมูลประวัติยังถูกต้อง
        EmployeeForm::where(['employee_id' => $employee->id, 'form' => 'profile'])->update(['confirmed_at' => now()]);

        return redirect()->route('liff.tax')->with('ok', 'ยืนยันข้อมูลลดหย่อนและข้อมูลประวัติปี '.($year + 543).' แล้ว');
    }

    private function year(string $form): int
    {
        return $form === 'tax' ? (int) today()->year : 0;
    }

    /** @return Collection<string, EmployeeForm> */
    private function rows(Employee $employee, string $form, int $year): Collection
    {
        return EmployeeForm::where(['employee_id' => $employee->id, 'form' => $form, 'year' => $year])->get()->keyBy('section');
    }

    private function copyLastYear(Employee $employee, int $year): void
    {
        foreach ($this->rows($employee, 'tax', $year - 1)->except('personal') as $last) {
            EmployeeForm::create(['employee_id' => $employee->id, 'form' => 'tax', 'year' => $year, 'section' => $last->section, 'data' => $last->data]);
        }
    }

    /** ค่าตั้งต้นจากทะเบียนพนักงาน (นำเข้าจาก LegacyHR) */
    private function defaults(Employee $employee, string $form, string $section): array
    {
        $columns = match ("{$form}.{$section}") {
            'profile.personal' => ['prefix', 'first_name', 'last_name', 'name_en', 'nickname', 'birth_date', 'gender', 'national_id'],
            'profile.address' => ['phone', 'email'],
            default => [],
        };

        return $columns ? [array_filter(array_combine($columns, array_map(fn (string $c) => $c === 'birth_date' ? $employee->birth_date?->toDateString() : $employee->{$c}, $columns)))] : [];
    }
}
