<?php

namespace App\Http\Controllers\Liff;

use App\Http\Middleware\LiffEmployee;
use App\Models\DocumentRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ข้อมูลของฉัน › ขอเอกสาร (ข้อกำหนด 9.5) — ยื่น · ดูสถานะ · ยกเลิกได้ก่อน HR รับคำขอ */
class DocumentController
{
    public function index(Request $request): View
    {
        $employee = LiffEmployee::of($request);

        return view('liff.documents', [
            'requests' => DocumentRequest::where('employee_id', $employee->id)->latest('id')->limit(20)->get(),
            'used' => DocumentRequest::usedTypesThisMonth($employee),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = LiffEmployee::of($request);
        $input = $request->validate([
            'type' => ['required', Rule::in(array_keys(DocumentRequest::TYPES)), Rule::notIn(DocumentRequest::usedTypesThisMonth($employee))],
            'purpose' => ['required', Rule::in(array_keys(DocumentRequest::PURPOSES))],
            'purpose_note' => ['required_if:purpose,other', 'nullable', 'string', 'max:255'],
            'copies' => ['required', 'integer', 'min:1', 'max:5'],
            'language' => ['required', Rule::in(array_keys(DocumentRequest::LANGUAGES))],
            'agency' => ['nullable', 'string', 'max:255'],
        ], ['type.not_in' => 'เดือนนี้คุณขอเอกสารชนิดนี้แล้ว ขอได้เดือนละ 1 ครั้งต่อชนิด'],
            ['type' => 'ชนิดเอกสาร', 'purpose' => 'วัตถุประสงค์', 'purpose_note' => 'รายละเอียดวัตถุประสงค์', 'copies' => 'จำนวนฉบับ', 'language' => 'ภาษา', 'agency' => 'หน่วยงานที่จะยื่น']);

        $document = DocumentRequest::create(['employee_id' => $employee->id] + $input);

        return redirect()->route('liff.documents')->with('ok', "ส่งคำขอ {$document->number()} แล้ว ฝ่ายบุคคลดำเนินการภายใน ".DocumentRequest::DUE_WORKING_DAYS.' วันทำการ');
    }

    public function cancel(Request $request, DocumentRequest $document): RedirectResponse
    {
        abort_unless($document->employee_id === LiffEmployee::of($request)->id && $document->status === 'submitted', 403);
        $document->update(['status' => 'cancelled']);

        return back()->with('ok', "ยกเลิกคำขอ {$document->number()} แล้ว");
    }
}
