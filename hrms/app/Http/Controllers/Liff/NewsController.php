<?php

namespace App\Http\Controllers\Liff;

use App\Http\Middleware\LiffEmployee;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** เมนู "ข่าวสาร" (ข้อกำหนด 11): อ่านประกาศ + กดรับทราบ */
class NewsController
{
    public function index(Request $request): View
    {
        return view('liff.news.index', [
            'items' => Announcement::visible()->orderByDesc('published_at')->limit(50)->get(),
            'reads' => AnnouncementRead::where('employee_id', LiffEmployee::of($request)->id)->get()->keyBy('announcement_id'),
        ]);
    }

    public function show(Request $request, int $id): View
    {
        $item = Announcement::visible()->findOrFail($id);

        return view('liff.news.show', ['item' => $item, 'file' => $item->attachment_path ? self::fileUrl($item) : null, 'read' => AnnouncementRead::firstOrCreate(
            ['announcement_id' => $item->id, 'employee_id' => LiffEmployee::of($request)->id], ['read_at' => now()],
        )]);
    }

    /**
     * ลิงก์ไฟล์แนบแบบมีลายเซ็น อายุ 30 นาที — เปิดนอก LINE ได้ (openExternalBrowser) เพราะ LINE บน Android แสดง PDF ในตัวไม่ได้
     * shortcut: ใครได้ลิงก์ไปก็เปิดได้ภายใน 30 นาที, ถ้ามีประกาศลับเฉพาะกลุ่มค่อยผูกกับ session
     */
    public static function fileUrl(Announcement $item): string
    {
        return URL::temporarySignedRoute('news.file', now()->addMinutes(30), ['id' => $item->id, 'openExternalBrowser' => 1]);
    }

    public function file(int $id): StreamedResponse
    {
        $item = Announcement::visible()->whereNotNull('attachment_path')->findOrFail($id);

        return Storage::disk('local')->response($item->attachment_path, 'announcement-'.$item->id.'.'.pathinfo($item->attachment_path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store']);
    }

    public function acknowledge(Request $request, int $id): RedirectResponse
    {
        $item = Announcement::visible()->where('requires_ack', true)->findOrFail($id);
        AnnouncementRead::firstOrCreate(['announcement_id' => $item->id, 'employee_id' => LiffEmployee::of($request)->id], ['read_at' => now()])
            ->fill(['acknowledged_at' => now()])->save();

        return back()->with('ok', 'บันทึกการรับทราบแล้ว');
    }

    /** จำนวนประกาศที่ยังไม่ได้เปิด หรือยังไม่ได้กดรับทราบ — ใช้ขึ้นตัวเลขที่หน้าแรก */
    public static function unread(int $employeeId): int
    {
        $reads = AnnouncementRead::where('employee_id', $employeeId)->get()->keyBy('announcement_id');

        return Announcement::visible()->get(['id', 'requires_ack'])
            ->filter(fn (Announcement $item) => ! $reads->has($item->id) || ($item->requires_ack && ! $reads[$item->id]->acknowledged_at))->count();
    }
}
