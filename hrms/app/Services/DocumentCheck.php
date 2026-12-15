<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * ตรวจไฟล์แนบของใบลาด้วย Gemini ว่าเป็นเอกสารที่เกี่ยวข้องจริงหรือไม่ (เช่น ใบรับรองแพทย์)
 * ไฟล์ถูกส่งไป Google เพื่ออ่านครั้งเดียว ระบบเก็บเฉพาะผลตรวจ ไม่เก็บข้อความในเอกสาร
 */
class DocumentCheck
{
    public static function enabled(): bool
    {
        return filled(config('services.gemini.key'));
    }

    /**
     * @return 'ok'|'mismatch'|'unverified'  mismatch = มั่นใจว่าไม่ใช่เอกสารที่ต้องการ · unverified = ไม่แน่ใจ/ตรวจไม่ได้ (ให้ผ่าน ฝ่ายบุคคลตรวจเอง)
     */
    public function check(string $path, string $expected): string
    {
        try {
            $mime = Storage::disk('local')->mimeType($path) ?: 'application/octet-stream';
            $response = Http::withHeaders(['x-goog-api-key' => config('services.gemini.key')])->timeout(25)
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.config('services.gemini.model').':generateContent', [
                    'contents' => [['parts' => [
                        ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode(Storage::disk('local')->get($path))]],
                        ['text' => "พนักงานแนบไฟล์นี้เป็นหลักฐานประกอบใบลา เอกสารที่ต้องการคือ: {$expected}\n"
                            .'อ่านไฟล์แล้วตอบว่าเป็นเอกสารประเภทที่ต้องการหรือไม่ (match) และมั่นใจในคำตอบหรือไม่ (confident) — ภาพเบลอ อ่านไม่ออก หรือก้ำกึ่ง ให้ confident = false'],
                    ]]],
                    'generationConfig' => ['responseMimeType' => 'application/json', 'responseSchema' => [
                        'type' => 'OBJECT', 'required' => ['match', 'confident'],
                        'properties' => ['match' => ['type' => 'BOOLEAN'], 'confident' => ['type' => 'BOOLEAN']],
                    ]],
                ])->throw();
            $answer = json_decode((string) $response->json('candidates.0.content.parts.0.text'), true);
        } catch (Throwable $e) {
            report($e);

            return 'unverified';   // ระบบตรวจล่มไม่ควรทำให้พนักงานยื่นลาไม่ได้
        }

        return match (true) {
            ! is_array($answer) || ! ($answer['confident'] ?? false) => 'unverified',
            (bool) ($answer['match'] ?? false) => 'ok',
            default => 'mismatch',
        };
    }
}
