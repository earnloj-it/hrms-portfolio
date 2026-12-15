<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use App\Models\PdpaConsent;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ทุกหน้าของพนักงานใน LINE (LIFF): ต้องยืนยันตัวตนกับ LINE แล้ว + ผูกบัญชีกับพนักงานที่ยังไม่พ้นสภาพ
 * ไม่ใช้งานเกิน 10 นาที = ต้องยืนยันกับ LINE ใหม่ (ข้อกำหนด 9.6)
 */
class LiffEmployee
{
    public const SESSION_KEY = 'liff.line_user_id';

    private const SEEN_KEY = 'liff.seen_at';

    public const IDLE_SECONDS = 600;

    public function handle(Request $request, Closure $next): Response
    {
        abort_if(! config('hr.liff_id') || ! config('hr.line_login_channel_id'), 503, 'ยังไม่เปิดใช้งาน LIFF');

        $session = $request->session();
        if ($session->has(self::SESSION_KEY) && now()->timestamp - (int) $session->get(self::SEEN_KEY, 0) > self::IDLE_SECONDS) {
            $session->forget(self::SESSION_KEY);
        }
        if (! $session->has(self::SESSION_KEY)) {
            // จำหน้าที่จะเปิดไว้เฉพาะคำขอแบบ GET — หน้ายืนยันตัวตนพากลับมาเอง
            return redirect()->route('liff.entry', $request->isMethod('GET') ? ['to' => '/'.$request->path()] : []);
        }
        $session->put(self::SEEN_KEY, now()->timestamp);

        $employee = Employee::where('line_user_id', $session->get(self::SESSION_KEY))->first();
        if (! $employee?->canUseLiff()) {
            return redirect()->route('liff.link');
        }
        $request->attributes->set('liffEmployee', $employee);
        // ยังไม่ยินยอม PDPA ฉบับปัจจุบัน (ผูกไว้ก่อนมีหน้ายินยอม หรือประกาศขึ้นฉบับใหม่) → ต้องกดยินยอมก่อนใช้งาน
        if (! $request->routeIs('liff.consent*') && ! PdpaConsent::current($employee)) {
            return redirect()->route('liff.consent');
        }

        return $next($request);
    }

    public static function of(Request $request): Employee
    {
        return $request->attributes->get('liffEmployee');
    }
}
