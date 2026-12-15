<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeFace;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * เทียบใบหน้าตอนลงเวลาสำรอง — โมเดลรันบนบริการ deepface ของบริษัทเอง (config hr.face) ภาพไม่ออกนอกบริษัท
 * ระบบนี้ได้แค่ "แม่แบบ" (ชุดตัวเลข) กลับมา แล้วเทียบระยะเอง: ไม่เก็บรูปทั้งตอนบันทึกและตอนสแกน
 * เซิร์ฟเวอร์ตัดสินเอง ไม่เชื่อผลจากมือถือ · ยังไม่ได้ตั้ง HR_FACE_URL = ปิด (ลงเวลาด้วยภาพถ่ายแบบเดิม)
 * โหมดทดลอง (HR_FACE_MOCK ไม่มี url): ขั้นตอนเหมือนจริง แต่เก็บภาพใบหน้าเข้ารหัสแทนแม่แบบ และยังไม่เทียบ — ใครสแกนก็ผ่าน
 */
class FaceService
{
    public static function enabled(): bool
    {
        return filled(config('hr.face.url')) || config('hr.face.mock');
    }

    public static function mock(): bool
    {
        return config('hr.face.mock') && blank(config('hr.face.url'));
    }

    /** ใบหน้าที่บันทึกในโหมดทดลองใช้เทียบจริงไม่ได้ — พอเปิดเทียบจริงต้องบันทึกใหม่ */
    public static function model(): string
    {
        return self::mock() ? 'mock' : config('hr.face.model');
    }

    /** @throws RuntimeException ข้อความภาษาไทยสำหรับแสดงให้พนักงาน */
    public function enroll(Employee $employee, UploadedFile $photo): EmployeeFace
    {
        // บันทึกทับไม่ได้ — กันคนอื่นถือเครื่องมาบันทึกหน้าตัวเองแทน ต้องให้ฝ่ายบุคคลล้างก่อน
        if (EmployeeFace::where('employee_id', $employee->id)->where('model', self::model())->exists()) {
            throw new RuntimeException('บันทึกใบหน้าไว้แล้ว ถ้าต้องการบันทึกใหม่กรุณาติดต่อฝ่ายบุคคล');
        }

        $embedding = self::mock() ? [] : $this->embed($photo);
        // โหมดทดลองเก็บภาพ (เข้ารหัส) · โหมดจริงไม่เก็บภาพ และลบภาพที่ค้างจากโหมดทดลอง
        self::mock() ? Storage::disk('local')->put(EmployeeFace::photoPath($employee->id), Crypt::encryptString($photo->getContent()))
            : Storage::disk('local')->delete(EmployeeFace::photoPath($employee->id));

        return EmployeeFace::updateOrCreate(['employee_id' => $employee->id], ['embedding' => $embedding, 'model' => self::model(), 'consented_at' => now()]);
    }

    /**
     * @return float|null ระยะห่างจากใบหน้าที่บันทึกไว้ (ผ่านเกณฑ์แล้ว) · null = โหมดทดลอง ไม่ได้เทียบ
     *
     * @throws RuntimeException
     */
    public function verify(Employee $employee, UploadedFile $photo): ?float
    {
        $face = EmployeeFace::where('employee_id', $employee->id)->where('model', self::model())->first();
        if (! $face) {
            throw new RuntimeException('ยังไม่ได้บันทึกใบหน้า กรุณาบันทึกใบหน้าก่อนลงเวลา');
        }
        if (self::mock()) {
            return null;
        }
        $distance = self::distance($face->embedding, $this->embed($photo));
        if ($distance > config('hr.face.threshold')) {
            throw new RuntimeException('ใบหน้าไม่ตรงกับที่บันทึกไว้ ลองใหม่ในที่สว่าง ถ้ายังไม่ผ่านให้ยื่นใบบันทึกเวลา');
        }

        return $distance;
    }

    /** @return list<float> */
    private function embed(UploadedFile $photo): array
    {
        try {
            $response = Http::withToken((string) config('hr.face.token'))->timeout(30)
                ->attach('img', $photo->getContent(), 'face.jpg')
                // enforce_detection ต้องเปิดเสมอ: ปิดแล้วรูปที่ไม่มีใบหน้าก็ได้แม่แบบ และเทียบ "ตรงกัน" ได้
                ->post(rtrim(config('hr.face.url'), '/').'/represent', [
                    'model_name' => config('hr.face.model'), 'detector_backend' => config('hr.face.detector'), 'enforce_detection' => 'true',
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('ระบบสแกนใบหน้าไม่พร้อมใช้งาน ลองใหม่อีกครั้ง หรือยื่นใบบันทึกเวลาแทน');
        }
        if ($response->status() === 400) {
            throw new RuntimeException('ไม่พบใบหน้าในภาพ วางใบหน้าให้อยู่ในกรอบ ในที่สว่าง แล้วลองใหม่');
        }
        $faces = $response->json('results');
        if (! $response->successful() || ! is_array($faces)) {
            report(new RuntimeException('deepface ตอบ '.$response->status()));
            throw new RuntimeException('ระบบสแกนใบหน้าไม่พร้อมใช้งาน ลองใหม่อีกครั้ง หรือยื่นใบบันทึกเวลาแทน');
        }
        if (count($faces) !== 1) {
            throw new RuntimeException('ในภาพมีมากกว่าหนึ่งใบหน้า ให้มีเฉพาะคุณอยู่ในกรอบ แล้วลองใหม่');
        }

        return array_map('floatval', $faces[0]['embedding']);
    }

    /** ระยะ cosine ระหว่างแม่แบบสองชุด: 0 = เหมือนกัน */
    public static function distance(array $a, array $b): float
    {
        $dot = $na = $nb = 0.0;
        foreach ($a as $i => $value) {
            $dot += $value * ($b[$i] ?? 0);
            $na += $value ** 2;
            $nb += ($b[$i] ?? 0) ** 2;
        }

        return $na && $nb ? 1 - $dot / sqrt($na * $nb) : 1.0;
    }
}
