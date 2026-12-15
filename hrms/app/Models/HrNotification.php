<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Http;

/**
 * ข้อความ LINE ของ HR (ข้อกำหนด 8) — ACME-HRMS ตัดสินว่าใครได้รหัสไหน ระดับไหน แล้วส่งให้ n8n (HR-NOTIFY) เป็นคนส่ง LINE
 * n8n จัดเวลาตามระดับ: urgent ทันที · normal 08:00–18:00 · summary รวมเป็นข้อความเดียว 17:30
 * ปุ่มทุกปุ่มเปิดหน้า LIFF ผ่าน /liff/n/{id} เพื่อบันทึกเวลาที่ผู้รับกด
 */
class HrNotification extends Model
{
    public const LEVELS = ['urgent' => 'ด่วน', 'normal' => 'ปกติ', 'summary' => 'สรุป'];

    public const STATUSES = ['queued' => 'รอส่ง', 'sent' => 'ส่งแล้ว', 'failed' => 'ส่งไม่สำเร็จ', 'skipped' => 'ไม่ได้ส่ง'];

    private const MAX_ATTEMPTS = 3; // ข้อ 8.8 ส่งซ้ำ 3 ครั้ง แล้วขึ้นเป็นตัวเลขในระบบ

    protected $guarded = [];

    protected function casts(): array
    {
        return ['buttons' => 'array', 'sent_at' => 'datetime', 'clicked_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * เข้าคิว 1 ข้อความ — $key ซ้ำ = เคยส่งแล้ว ไม่ส่งอีก (เตือนตามเวลา)
     *
     * @param  array<string, string>  $buttons  label => path ใต้ /liff
     */
    public static function send(?Employee $to, string $code, string $title, string $body, array $buttons = [], string $level = 'normal', ?string $key = null): ?self
    {
        if (! $to || ($key && self::where('dedupe_key', $key)->exists())) {
            return null;
        }

        return self::create([
            'employee_id' => $to->id, 'code' => $code, 'level' => $level, 'title' => $title, 'body' => $body, 'dedupe_key' => $key,
            'buttons' => collect(array_slice($buttons, 0, 3, true))->map(fn (string $path, string $label) => compact('label', 'path'))->values()->all(),
        ]);
    }

    /** ส่งคิวให้ n8n — เรียกจาก schedule ทุกนาที; ยังไม่ตั้ง HR_NOTIFY_URL = เก็บไว้ในคิว */
    public static function dispatchQueued(): int
    {
        if (! config('hr.notify_url')) {
            return 0;
        }
        // shortcut: ข้อความค้างคิวเกิน 1 วัน (n8n ล่มนาน) ไม่ส่งแล้ว เพราะเรื่องเลยเวลาไปแล้ว — ถ้าต้องส่งตามหลังค่อยเปลี่ยนเป็นสรุปรวม
        self::where('status', 'queued')->where('created_at', '<', now()->subDay())->update(['status' => 'skipped', 'error' => 'ค้างคิวเกิน 1 วัน']);

        $sent = 0;
        foreach (self::where('status', 'queued')->with('employee')->oldest('id')->limit(200)->get() as $message) {
            $sent += $message->deliver() ? 1 : 0;
        }

        return $sent;
    }

    private function deliver(): bool
    {
        if (! $this->employee?->line_user_id || ! $this->employee->canUseLiff()) {
            $this->update(['status' => 'skipped', 'error' => 'ไม่ได้ผูก LINE']);

            return false;
        }
        if (config('hr.notify_only') && ! in_array($this->employee->employee_code, config('hr.notify_only'), true)) {
            $this->update(['status' => 'skipped', 'error' => 'ไม่อยู่ในรายชื่อช่วงทดสอบ']);

            return false;
        }

        $error = rescue(function () {
            $response = Http::withToken((string) config('hr.notify_token'))->timeout(10)->post(config('hr.notify_url'), [
                'id' => $this->id, 'code' => $this->code, 'level' => $this->level, 'tone' => $this->tone(), 'to' => $this->employee->line_user_id,
                'title' => $this->title, 'body' => $this->body,
                'buttons' => collect($this->buttons)->keys()->map(fn (int $i) => ['label' => $this->buttons[$i]['label'], 'url' => self::liffUrl("/liff/n/{$this->id}?b={$i}")])->all(),
            ]);

            return $response->successful() ? null : 'HTTP '.$response->status();
        }, fn (\Throwable $e) => mb_substr($e->getMessage(), 0, 250), false);

        $attempts = $this->attempts + 1;
        $this->update($error === null
            ? ['status' => 'sent', 'attempts' => $attempts, 'sent_at' => now(), 'error' => null]
            : ['status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'queued', 'attempts' => $attempts, 'error' => $error]);

        return $error === null;
    }

    /**
     * สีหัวการ์ดที่ n8n ใช้: red ต้องทำทันที · yellow ต้องทำแต่ไม่รีบ · green แจ้งให้ทราบ (ตกลงกับผู้ใช้ 11 ธ.ค. 2569)
     * ด่วน = แดง · ลงเวลาสำเร็จ / ประกาศ / ผลอนุมัติที่ผ่าน = เขียว · ที่เหลือ = เหลือง
     */
    public function tone(): string
    {
        return match (true) {
            $this->code === 'N00', $this->code === 'N31' => 'green',
            $this->code === 'N01', $this->code === 'N03' => 'yellow', // เตือนลืมลงเวลาส่งระดับด่วนเพื่อให้ถึงทันเวลา แต่ไม่ใช่เรื่องรีบ
            $this->level === 'urgent' => 'red',
            in_array($this->code, ['N19', 'N07', 'N48'], true) && ! str_contains($this->title, 'ไม่อนุมัติ') => 'green',
            $this->code === 'DOC' && ! str_contains($this->title, 'ปฏิเสธ') => 'green', // คำขอเอกสาร (9.5) ไม่มีรหัส N ในข้อกำหนด
            default => 'yellow',
        };
    }

    /** /liff/leave → https://liff.line.me/{LIFF_ID}/leave (LINE ต่อ path ท้าย endpoint /liff ให้) */
    public static function liffUrl(string $path): string
    {
        return 'https://liff.line.me/'.config('hr.liff_id').substr($path, strlen('/liff'));
    }
}
