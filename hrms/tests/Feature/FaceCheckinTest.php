<?php

namespace Tests\Feature;

use App\Filament\Pages\CheckIn;
use App\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Models\AttendancePunch;
use App\Models\CheckinLocation;
use App\Models\Employee;
use App\Models\EmployeeFace;
use App\Models\PdpaConsent;
use App\Models\Shift;
use App\Models\User;
use App\Services\FaceService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/** ลงเวลาสำรองด้วยการสแกนใบหน้า (ผู้ใช้กำหนด 14 ธ.ค. 2569) — บริการ deepface ถูกจำลองด้วย Http::fake */
class FaceCheckinTest extends TestCase
{
    use RefreshDatabase;

    private const ME = [1.0, 0.0, 0.0];

    private const ME_AGAIN = [0.9, 0.1, 0.0];      // ระยะ ~0.006 = คนเดียวกัน

    private const SOMEONE_ELSE = [0.0, 1.0, 0.0];  // ระยะ 1.0 = คนละคน

    private Employee $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['hr.liff_id' => 'x', 'hr.line_login_channel_id' => 'y', 'hr.face.url' => 'http://face.test', 'hr.face.token' => 'secret']);
        $this->seed(RolePermissionSeeder::class);
        Shift::create(['code' => 'OFFICE', 'name' => 'สำนักงาน', 'start_time' => '08:00', 'end_time' => '17:00', 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true]);
        $this->staff = tap(Employee::create(['employee_code' => '3', 'scan_pin' => '3', 'first_name' => 'ช่าง'])->forceFill(['line_user_id' => str_pad('U3', 33, '0')]))->save();
        PdpaConsent::record($this->staff, $this->staff->line_user_id);
        CheckinLocation::create(['name' => 'ไซต์ A', 'latitude' => 13.7563, 'longitude' => 100.5018, 'radius_m' => 100, 'allow_all_employees' => true]);
    }

    /** deepface ตอบแม่แบบชุดนี้ (หรือ 400 = ไม่พบใบหน้า เมื่อส่ง null) */
    private function faceReturns(?array ...$embeddings): void
    {
        Http::fake(['face.test/*' => Http::sequence(array_map(fn (?array $e) => $e === null
            ? Http::response(['error' => 'Face could not be detected'], 400)
            : Http::response(['results' => [['embedding' => $e, 'face_confidence' => 0.95]]]), $embeddings))]);
    }

    private function liff(): static
    {
        return $this->withSession(['liff.line_user_id' => $this->staff->line_user_id, 'liff.seen_at' => now()->timestamp])->withCookie(CheckIn::DEVICE_COOKIE, str_repeat('d', 64));
    }

    private function enroll(array $post = ['consent' => '1']): TestResponse
    {
        return $this->liff()->post('/liff/time/face', $post + ['selfie' => UploadedFile::fake()->image('face.jpg')]);
    }

    private function enrolled(): void
    {
        EmployeeFace::create(['employee_id' => $this->staff->id, 'embedding' => self::ME, 'model' => 'SFace', 'consented_at' => now()]);
    }

    private function punch(): TestResponse
    {
        return $this->liff()->post('/liff/time/checkin', ['direction' => 'in', 'latitude' => 13.7563, 'longitude' => 100.5018, 'accuracy' => 12, 'selfie' => UploadedFile::fake()->image('face.jpg')]);
    }

    public function test_enrolling_needs_consent_and_keeps_only_an_encrypted_template(): void
    {
        $this->liff()->get('/liff/time/checkin')->assertOk()->assertSee('ยังไม่ได้บันทึกใบหน้า')->assertDontSee('name="direction"', false);
        $this->liff()->get('/liff/time/face')->assertOk()->assertSee('ข้อมูลชีวภาพ (PDPA)');

        $this->faceReturns(self::ME);
        $this->enroll([])->assertSessionHasErrors('consent');
        $this->assertSame(0, EmployeeFace::count());
        Http::assertNothingSent();

        $this->enroll()->assertRedirect('/liff/time/checkin')->assertSessionHas('ok');
        $face = EmployeeFace::sole();
        $this->assertEquals([self::ME, 'SFace'], [$face->embedding, $face->model]);
        $this->assertNotNull($face->consented_at);
        $this->assertStringNotContainsString('[', DB::table('employee_faces')->value('embedding'));   // เข้ารหัสในฐานข้อมูล
        $this->assertSame([], Storage::disk('local')->allFiles());                                         // ไม่เก็บรูป
        Http::assertSent(fn ($request) => $request->url() === 'http://face.test/represent' && $request->hasHeader('Authorization', 'Bearer secret')
            && str_contains($request->body(), 'enforce_detection') && str_contains($request->body(), 'SFace'));

        // บันทึกทับเองไม่ได้ — ต้องให้ฝ่ายบุคคลล้างก่อน
        $this->enroll()->assertSessionHasErrors('selfie');
        $this->liff()->get('/liff/time/face')->assertOk()->assertSee('บันทึกใบหน้าแล้ว')->assertDontSee('name="consent"', false);
        $this->liff()->get('/liff/time/checkin')->assertSee('name="direction"', false)->assertDontSee('ภาพถ่ายหน้างาน');
    }

    public function test_punch_needs_a_matching_face_and_stores_no_photo(): void
    {
        $this->punch()->assertSessionHasErrors(['direction' => 'ยังไม่ได้บันทึกใบหน้า กรุณาบันทึกใบหน้าก่อนลงเวลา']);

        $this->faceReturns(self::ME, self::SOMEONE_ELSE, null, self::ME_AGAIN);
        $this->enroll();
        $this->punch()->assertSessionHasErrors('direction');       // ใบหน้าคนอื่น
        $this->assertStringContainsString('ใบหน้าไม่ตรง', session('errors')->first('direction'));
        $this->punch()->assertSessionHasErrors('direction');       // ไม่มีใบหน้าในภาพ
        $this->assertStringContainsString('ไม่พบใบหน้า', session('errors')->first('direction'));
        $this->assertSame(0, AttendancePunch::count());

        $this->punch()->assertSessionHas('ok');
        $punch = AttendancePunch::sole();
        $this->assertSame('gps', $punch->source);
        $this->assertNull($punch->selfie_path);
        $this->assertEqualsWithDelta(0.006, (float) $punch->face_distance, 0.001);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_out_of_radius_is_rejected_before_the_face_service_is_called(): void
    {
        $this->enrolled();
        Http::fake(['face.test/*' => fn () => $this->fail('ไม่ควรส่งภาพไปเทียบเมื่ออยู่นอกรัศมี')]);

        $this->liff()->post('/liff/time/checkin', ['direction' => 'in', 'latitude' => 13.90, 'longitude' => 100.5018, 'accuracy' => 12, 'selfie' => UploadedFile::fake()->image('face.jpg')])
            ->assertSessionHasErrors('direction');
        $this->assertSame(0, AttendancePunch::count());
    }

    public function test_face_service_down_gives_a_clear_message_and_no_punch(): void
    {
        $this->enrolled();
        Http::fake(['face.test/*' => Http::response('boom', 500)]);

        $this->punch()->assertSessionHasErrors('direction');
        $this->assertStringContainsString('ระบบสแกนใบหน้าไม่พร้อมใช้งาน', session('errors')->first('direction'));
        $this->assertSame(0, AttendancePunch::count());
    }

    public function test_hr_clears_a_face_and_resigned_employees_are_purged(): void
    {
        $this->faceReturns(self::ME, self::ME);
        $this->enroll();
        $hr = User::factory()->create();
        $hr->assignRole('hr_manager');

        Livewire::actingAs($hr)->test(ViewEmployee::class, ['record' => $this->staff->id])->callAction('clearFace');
        $this->assertSame(0, EmployeeFace::count());

        // ล้างแล้วบันทึกใหม่ได้ · พ้นสภาพ = งานกลางคืนลบให้
        $this->enroll()->assertSessionHas('ok');
        $this->staff->update(['status' => 'resigned']);
        Artisan::call('schedule:test', ['--name' => 'checkin:purge-faces']);
        $this->assertSame(0, EmployeeFace::count());
    }

    public function test_without_a_face_service_the_photo_flow_is_unchanged(): void
    {
        config(['hr.face.url' => null]);
        $this->assertFalse(FaceService::enabled());

        $this->liff()->get('/liff/time/checkin')->assertOk()->assertSee('ภาพถ่ายหน้างาน')->assertDontSee('สแกนใบหน้า');
        $this->liff()->get('/liff/time/face')->assertNotFound();
        $this->punch()->assertSessionHas('ok');
        $this->assertNotNull(AttendancePunch::sole()->selfie_path);
    }

    /** โหมดทดลอง (ยังไม่มีเครื่องรัน deepface): ขั้นตอนเหมือนจริง เก็บภาพใบหน้าเข้ารหัส ไม่เรียกบริการ ไม่เทียบ */
    public function test_mock_mode_enrolls_a_photo_and_requires_it_without_matching(): void
    {
        config(['hr.face.url' => null, 'hr.face.mock' => true]);
        Http::preventStrayRequests();   // โหมดทดลองต้องไม่เรียกบริการเทียบใบหน้า — เรียกเมื่อไรเทสล้ม

        $this->liff()->get('/liff/time/checkin')->assertOk()->assertSee('ยังไม่ได้บันทึกใบหน้า')->assertDontSee('ตรวจด้วยตา');
        $this->punch()->assertSessionHasErrors(['direction' => 'ยังไม่ได้บันทึกใบหน้า กรุณาบันทึกใบหน้าก่อนลงเวลา']);
        $this->enroll([])->assertSessionHasErrors('consent');

        $photo = UploadedFile::fake()->image('face.jpg');
        $this->liff()->post('/liff/time/face', ['consent' => '1', 'selfie' => $photo])->assertSessionHas('ok');
        $this->assertSame('mock', EmployeeFace::sole()->model);
        $stored = Storage::disk('local')->get(EmployeeFace::photoPath($this->staff->id));
        $this->assertSame($photo->getContent(), Crypt::decryptString($stored));   // เก็บภาพไว้ และเข้ารหัส
        $this->enroll()->assertSessionHasErrors('selfie');                         // บันทึกทับเองไม่ได้

        $this->liff()->get('/liff/time/checkin')->assertSee('สแกนใบหน้า')->assertSee('name="direction"', false);
        $this->punch()->assertSessionHas('ok');
        $punch = AttendancePunch::sole();
        $this->assertNull($punch->face_distance);
        $this->assertNotNull($punch->selfie_path);   // ไม่ได้เทียบ จึงยังเก็บภาพตอนลงเวลาเป็นหลักฐาน

        // ฝ่ายบุคคลล้าง = ภาพหายด้วย · เปิดเทียบจริงภายหลัง = ใบหน้าโหมดทดลองใช้ไม่ได้ ต้องบันทึกใหม่ และภาพเดิมถูกลบ
        $hr = User::factory()->create();
        $hr->assignRole('hr_manager');
        Livewire::actingAs($hr)->test(ViewEmployee::class, ['record' => $this->staff->id])->callAction('clearFace');
        Storage::disk('local')->assertMissing(EmployeeFace::photoPath($this->staff->id));
        $this->enroll()->assertSessionHas('ok');
        config(['hr.face.url' => 'http://face.test', 'hr.face.mock' => false]);
        $this->faceReturns(self::ME);
        $this->liff()->get('/liff/time/checkin')->assertSee('ยังไม่ได้บันทึกใบหน้า');
        $this->enroll()->assertSessionHas('ok');
        $this->assertSame('SFace', EmployeeFace::sole()->model);
        Storage::disk('local')->assertMissing(EmployeeFace::photoPath($this->staff->id));
    }

    public function test_cosine_distance(): void
    {
        $this->assertEqualsWithDelta(0.0, FaceService::distance([1, 2, 3], [2, 4, 6]), 1e-9);
        $this->assertEqualsWithDelta(1.0, FaceService::distance([1, 0], [0, 1]), 1e-9);
        $this->assertSame(1.0, FaceService::distance([0, 0], [1, 1]));   // แม่แบบว่าง = ไม่ตรงเสมอ
    }
}
