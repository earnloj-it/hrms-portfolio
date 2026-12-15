<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\PdpaConsent;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LiffLinkTest extends TestCase
{
    use RefreshDatabase;

    private const LINE_A = 'U0123456789abcdef0123456789abcdef';

    private const LINE_B = 'Uffffffffffffffffffffffffffffffff';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hr.liff_id' => '1234567890-abcdefgh', 'hr.line_login_channel_id' => '1234567890']);
        // LINE ตอบ userId ตาม ID token ที่ส่งไป: "token-A" → LINE_A, "token-B" → LINE_B, อื่น ๆ = token ใช้ไม่ได้
        Http::fake(['api.line.me/oauth2/v2.1/verify' => function ($request) {
            $sub = ['token-A' => self::LINE_A, 'token-B' => self::LINE_B][$request['id_token']] ?? null;

            return $sub && $request['client_id'] === '1234567890' ? Http::response(['sub' => $sub]) : Http::response(['error' => 'invalid_request'], 400);
        }]);
    }

    /** เปิด LIFF ด้วยบัญชี LINE นั้น (ล้าง session เดิมก่อน เหมือนเปิดจากมือถืออีกเครื่อง) */
    private function openAs(string $token)
    {
        $this->flushSession();

        return $this->postJson('/liff/session', ['id_token' => $token]);
    }

    public function test_employee_links_line_account_with_code_from_hr(): void
    {
        $employee = Employee::create(['employee_code' => '65005', 'first_name' => 'สมชาย']);
        $other = Employee::create(['employee_code' => '65006', 'first_name' => 'สมหญิง']);
        $link = fn (string $employeeCode, string $code) => $this->post('/liff/link', ['employee_code' => $employeeCode, 'code' => $code, 'privacy' => '1']);

        $this->get('/liff/me')->assertRedirect('/liff?to=%2Fliff%2Fme');                                    // ยังไม่ได้ยืนยันกับ LINE
        $link('65005', '123456')->assertRedirect('/liff');
        $this->openAs('forged')->assertUnauthorized();                                              // ID token ปลอม/หมดอายุ
        $this->openAs('token-A')->assertOk()->assertJson(['linked' => false]);
        $this->get('/liff/me')->assertRedirect('/liff/link');                                       // ยังไม่ผูก
        $link('65005', '123456')->assertSessionHasErrors('code');                                   // HR ยังไม่ออกรหัส

        $code = $employee->issueLineLinkCode();
        $this->assertNotSame($code, $employee->line_link_code);                                     // เก็บเป็น hash
        $link('65005', $code === '111111' ? '222222' : '111111')->assertSessionHasErrors('code');   // รหัสผิด
        $link('65005', $code)->assertRedirect('/liff/home');
        AttendanceDay::create(['employee_id' => $employee->id, 'work_date' => today(), 'day_type' => 'workday', 'status' => 'late', 'late_minutes' => 12]);
        $this->get('/liff/me')->assertOk()->assertSee('สมชาย')->assertSee('65005')->assertSee('12 นาที')->assertDontSee('สมหญิง');
        $this->openAs('token-A')->assertJson(['linked' => true]);

        // หน้าแรก: เมนูตามข้อ 6.1 — "อนุมัติ" เห็นเฉพาะคนที่มีลูกทีม
        $this->get('/liff/home')->assertOk()->assertSee('สมชาย')->assertSee('สาย 12 นาที')
            ->assertSee('href="'.route('liff.me').'"', false)->assertSee('ลางาน')->assertSee('ยังไม่เปิดใช้')->assertDontSee('อนุมัติ');
        $other->update(['manager_id' => $employee->id]);
        $this->get('/liff/home')->assertSee('อนุมัติ');

        $this->openAs('token-B');
        $link('65005', $code)->assertSessionHasErrors('code');                                      // รหัสใช้ได้ครั้งเดียว
        $this->openAs('token-A');
        $link('65006', $other->issueLineLinkCode())->assertSessionHasErrors('code');             // LINE นี้ผูกกับคนอื่นแล้ว
        $this->assertNull($other->fresh()->line_user_id);

        $this->travel(8)->days();                                                                   // รหัสหมดอายุใน 7 วัน
        $this->openAs('token-B');
        $expired = $other->issueLineLinkCode();
        $this->travel(8)->days();
        $link('65006', $expired)->assertSessionHasErrors('code');

        $employee->update(['status' => 'resigned']);                                                // พ้นสภาพ = ใช้ไม่ได้ทันที
        $this->openAs('token-A')->assertJson(['linked' => false]);
        $this->get('/liff/me')->assertRedirect('/liff/link');
    }

    public function test_employee_links_with_own_id_digits_and_birth_date(): void
    {
        $employee = Employee::create(['employee_code' => '65005', 'first_name' => 'สมชาย', 'national_id' => '1-8399-00123-45-6', 'birth_date' => '1990-03-05']);
        $this->openAs('token-A');
        $link = fn (array $data) => $this->post('/liff/link', $data + ['employee_code' => '65005', 'id4' => '3456', 'birth_day' => '5', 'birth_month' => '03', 'birth_year' => '2533', 'privacy' => '1']);

        $link(['id4' => '0000'])->assertSessionHasErrors('code');                                   // เลขบัตรผิด
        $link(['birth_year' => '2534'])->assertSessionHasErrors('code');                            // วันเกิดผิด
        $link(['id4' => null])->assertSessionHasErrors('code');                                     // ไม่กรอกทั้งสองทาง
        $this->assertNull($employee->fresh()->line_user_id);
        $link([])->assertRedirect('/liff/home');
        $this->assertNotNull($employee->fresh()->line_user_id);

        // คนที่ผูกแล้ว ใช้ข้อมูลตัวเองผูกซ้ำจาก LINE อื่นไม่ได้ (กันคนรู้ข้อมูลมาแย่งบัญชี)
        $first = $employee->fresh()->line_user_id;
        $this->openAs('token-B');
        $link([])->assertSessionHasErrors('code');
        $this->assertSame($first, $employee->fresh()->line_user_id);
    }

    public function test_pdpa_consent_is_required_before_linking_and_before_use(): void
    {
        $employee = Employee::create(['employee_code' => '65005', 'first_name' => 'สมชาย']);
        $code = $employee->issueLineLinkCode();
        $this->openAs('token-A');
        $this->get('/liff/link')->assertOk()->assertSee('ประกาศความเป็นส่วนตัว')->assertDontSee('ข้อมูลชีวภาพ');
        $this->get('/liff/privacy')->assertOk()->assertSee('ลบภายใน 7 วัน');

        // ไม่ติ๊กรับทราบ → ผูกไม่ได้ และรหัสยังใช้ได้
        $this->post('/liff/link', ['employee_code' => '65005', 'code' => $code])->assertSessionHasErrors('privacy');
        $this->assertNull($employee->fresh()->line_user_id);

        $this->post('/liff/link', ['employee_code' => '65005', 'code' => $code, 'privacy' => '1'])->assertRedirect('/liff/home');
        $consent = PdpaConsent::sole();
        $this->assertSame([PdpaConsent::VERSION, self::LINE_A], [$consent->notice_version, $consent->line_user_id]);
        $this->get('/liff/home')->assertOk();

        // ถอนความยินยอม (หรือประกาศขึ้นฉบับใหม่) → ต้องกดยินยอมก่อนใช้งานต่อ
        $consent->update(['withdrawn_at' => now()]);
        $this->get('/liff/me')->assertRedirect('/liff/consent');
        $this->get('/liff/consent')->assertOk()->assertSee('ยืนยัน');
        $this->post('/liff/consent')->assertSessionHasErrors('privacy');
        $this->post('/liff/consent', ['privacy' => '1'])->assertRedirect('/liff/home');
        $this->get('/liff/me')->assertOk();
        $this->get('/liff/consent')->assertRedirect('/liff/home');
        $this->assertNotNull(PdpaConsent::current($employee));

        // ฝ่ายบุคคลเห็นสถานะที่หน้าข้อมูลพนักงาน
        $this->seed(RolePermissionSeeder::class);
        $this->actingAs(tap(User::factory()->create())->assignRole('hr'))
            ->get("/admin/employees/{$employee->id}")->assertOk()->assertSee('PDPA: รับทราบประกาศแล้ว');
    }

    public function test_wrong_codes_are_locked_after_five_tries(): void
    {
        $code = Employee::create(['employee_code' => '65005', 'first_name' => 'สมชาย'])->issueLineLinkCode();
        $this->openAs('token-A');
        $link = fn (string $try) => $this->post('/liff/link', ['employee_code' => '65005', 'code' => $try, 'privacy' => '1']);

        foreach (range(1, 5) as $i) {
            $link('x')->assertSessionHasErrors('code');
        }
        $link($code)->assertSessionHasErrors('code');                                               // รหัสถูกก็ยังต้องรอ
        $this->assertNull(Employee::first()->line_user_id);
    }

    public function test_liff_is_closed_until_configured(): void
    {
        config(['hr.liff_id' => null]);
        $this->get('/liff')->assertStatus(503);
        $this->postJson('/liff/session', ['id_token' => 'token-A'])->assertStatus(503);
    }

    public function test_entry_skips_line_check_while_session_is_fresh(): void
    {
        $this->get('/liff')->assertOk()->assertSee('liff.init', false);

        $fresh = ['liff.line_user_id' => 'U'.str_repeat('a', 32), 'liff.seen_at' => now()->timestamp];
        $this->assertSame('liff.line_user_id', \App\Http\Middleware\LiffEmployee::SESSION_KEY);
        $this->withSession($fresh)->get('/liff')->assertRedirect(route('liff.home'));
        $this->withSession($fresh)->get('/liff?to=/liff/time')->assertRedirect(url('/liff/time'));
        $this->withSession($fresh)->get('/liff?liff.state='.urlencode('/n/12?b=0'))->assertRedirect(url('/liff/n/12?b=0'));
        $this->withSession($fresh)->get('/liff?liff.state='.urlencode('//evil.test'))->assertRedirect(route('liff.home'));
        // เกิน 10 นาที = ยืนยันตัวใหม่
        $this->withSession(['liff.seen_at' => now()->subMinutes(11)->timestamp] + $fresh)->get('/liff')->assertOk()->assertSee('liff.init', false);
    }
}
