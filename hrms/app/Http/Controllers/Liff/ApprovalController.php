<?php

namespace App\Http\Controllers\Liff;

use App\Http\Middleware\LiffEmployee;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\OtRequest;
use App\Models\User;
use App\Support\LiffRequests;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** เมนู "อนุมัติ" (ข้อกำหนด 7) + ยกเลิกคำขอของตัวเอง (6.4) */
class ApprovalController
{
    /** แท็บของหน้าอนุมัติ เรียงตามที่แสดง */
    private const TABS = ['leave' => 'ใบลา', 'ot' => 'OT', 'adjust' => 'ใบบันทึกเวลา'];

    public function index(Request $request): View
    {
        $approver = LiffEmployee::of($request);
        $items = self::awaiting($approver);
        $counts = collect(self::TABS)->map(fn (string $label, string $kind) => $items->where('kind', $kind)->count());
        // ไม่ระบุแท็บ = แท็บแรกที่มีรายการรอ (ลิงก์จากการ์ด LINE และหน้าแรกเปิดมาแล้วเห็นงานทันที)
        $tab = isset(self::TABS[$request->query('tab')]) ? $request->query('tab') : ($counts->filter()->keys()->first() ?? 'leave');
        $items = $items->where('kind', $tab)->values();
        $team = Employee::whereIn('id', $approver->subordinateIds())->where('status', '!=', 'resigned')->orderBy('employee_code')->get();

        return view('liff.approve', [
            'items' => $items,
            'tabs' => self::TABS,
            'tab' => $tab,
            'counts' => $counts,
            'bulk' => $tab === 'ot' ? self::bulkOt($items) : collect(),
            'team' => $team,
            'purchasing' => $approver->isPurchasing(),
            'today' => AttendanceDay::whereIn('employee_id', $team->modelKeys())->whereDate('work_date', today())->get()->keyBy('employee_id'),
        ]);
    }

    /** คิวของหัวหน้าทีม (งานลำดับ 2 ของหัวหน้าฝ่ายบุคคลอยู่หน้า "งาน HR") */
    private static function awaiting(Employee $approver): Collection
    {
        return LiffRequests::awaiting($approver)->reject(fn (array $row) => $row['hr'])->values();
    }

    /** OT ที่อนุมัติรวมได้ — OT เย็นคนขับต้องดูเวลาสแกนจริงทีละใบ จึงไม่รวม */
    private static function bulkOt(Collection $items): Collection
    {
        return $items->where('kind', 'ot')->pluck('request')->reject(fn (OtRequest $ot) => $ot->kind === OtRequest::DRIVER_PM)->values();
    }

    public function approveAllOt(Request $request): RedirectResponse
    {
        $approver = LiffEmployee::of($request);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        // อนุมัติเฉพาะใบที่อยู่ในกล่องยืนยันและยังรอคนนี้อยู่ — คำขอที่เข้ามาหลังเปิดหน้าไม่ถูกอนุมัติโดยไม่ได้เห็น
        $requests = self::bulkOt(self::awaiting($approver))->whereIn('id', $ids);
        foreach ($requests as $ot) {
            $ot->decideAs($approver, true);
            LiffRequests::afterChange($ot);
        }

        return back()->with('ok', 'อนุมัติ OT แล้ว '.$requests->count().' รายการ');
    }

    /** หน้า "งาน HR": ลำดับ 2 ของหัวหน้าฝ่ายบุคคล (ใบบันทึกเวลา ลาป่วย ลาตามกฎหมาย ฯลฯ) — ข้อกำหนด 5.3 ข้อ 3 พิจารณาใน LINE */
    public function hr(Request $request): View
    {
        $me = LiffEmployee::of($request);
        abort_unless(self::isHrHead($me), 403, 'หน้านี้สำหรับหัวหน้าฝ่ายบุคคล');

        return view('liff.hr', ['items' => LiffRequests::awaiting($me)->filter(fn (array $row) => $row['hr'])->values()]);
    }

    public static function isHrHead(Employee $employee): bool
    {
        $user = $employee->user;

        return $user !== null && $user->is_active && $user->hasAnyRole(User::HR_HEAD_ROLES);
    }

    public function decide(Request $request, string $kind, int $id): RedirectResponse
    {
        $record = LiffRequests::find($kind, $id);
        abort_unless($record->stageFor(LiffEmployee::of($request)) !== null, 403, 'รายการนี้ไม่ได้รอคุณอนุมัติ');
        $input = $request->validate([
            'approve' => ['required', 'boolean'],
            'note' => ['required_if:approve,0', 'nullable', 'string', 'max:255'],
        ], attributes: ['note' => 'เหตุผลที่ไม่อนุมัติ']);

        $record->decideAs(LiffEmployee::of($request), (bool) $input['approve'], $input['note'] ?? null);
        LiffRequests::afterChange($record);

        return back()->with('ok', match (true) {
            ! $input['approve'] => 'บันทึกไม่อนุมัติแล้ว',
            $record->isPending() => 'อนุมัติลำดับ 1 แล้ว ส่งต่อผู้อนุมัติลำดับ 2',
            default => 'อนุมัติแล้ว',
        });
    }

    public function cancel(Request $request, string $kind, int $id): RedirectResponse
    {
        $record = LiffRequests::find($kind, $id);
        abort_unless($record->employee_id === LiffEmployee::of($request)->id && $record->isPending() && ! $record->isManagedElsewhere() && ! $record->inLockedPeriod(), 403, 'ยกเลิกเองได้เฉพาะรายการที่ยังรออนุมัติ');
        $record->cancelAsOwner();
        LiffRequests::afterChange($record);

        return back()->with('ok', 'ยกเลิกแล้ว');
    }
}
