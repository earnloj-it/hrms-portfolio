<?php

namespace App\Models;

use App\Support\ThaiDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** ประกาศถึงพนักงาน (ข้อกำหนด 11) — reads = ใครเปิดอ่าน/กดรับทราบเมื่อไร */
class Announcement extends Model
{
    protected $fillable = ['title', 'body', 'attachment_path', 'published_at', 'expires_on', 'requires_ack', 'created_by'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'expires_on' => 'date', 'requires_ack' => 'boolean'];
    }

    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /** ที่พนักงานเห็นได้ตอนนี้: เผยแพร่แล้วและยังไม่หมดอายุ */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->where('published_at', '<=', now())
            ->where(fn (Builder $q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()));
    }

    /**
     * N31 การ์ด LINE "ประกาศใหม่" ถึงพนักงานทุกคนที่ผูก LINE — เรียกทุกนาที จึงส่งตามเวลาเผยแพร่ที่ตั้งไว้ (ข้อกำหนด 11.3)
     * shortcut: ดูย้อนหลัง 1 วันและถือว่าส่งแล้วเมื่อมีการ์ดของประกาศนั้นอยู่ — ถ้าต้องส่งให้คนที่ผูก LINE ทีหลังหรือแยกกลุ่มเป้าหมาย (11.2) ค่อยเก็บผู้รับรายคน
     */
    public static function notify(): int
    {
        $sent = 0;
        foreach (self::visible()->where('published_at', '>=', now()->subDay())->get() as $item) {
            if (HrNotification::where('dedupe_key', 'like', "N31-{$item->id}-%")->exists()) {
                continue;
            }
            $body = $item->title."\nประกาศเมื่อ\t".ThaiDate::day($item->published_at->toImmutable())
                .($item->requires_ack ? "\nการรับทราบ\tต้องกดรับทราบ" : '')
                .($item->attachment_path ? "\nเอกสารแนบ\tมี (เปิดดูในประกาศ)" : '')
                ."\n".Str::limit(Str::squish($item->body), 120);
            foreach (Employee::whereNotNull('line_user_id')->where('status', '!=', 'resigned')->get() as $employee) {
                $sent += HrNotification::send($employee, 'N31', 'HR · ประกาศใหม่', $body, [($item->requires_ack ? 'อ่านและรับทราบ' : 'อ่านประกาศ') => "/liff/news/{$item->id}"], key: "N31-{$item->id}-{$employee->id}") ? 1 : 0;
            }
        }

        return $sent;
    }
}
