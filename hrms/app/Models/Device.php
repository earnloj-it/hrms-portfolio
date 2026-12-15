<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Device extends Model
{
    protected $fillable = ['sn', 'name', 'location', 'site_id', 'is_active', 'last_ip', 'last_seen_at', 'push_version'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    // ออนไลน์ = เครื่อง poll getrequest มาภายใน 5 นาที (ปกติ poll ทุก ~30 วินาที)
    public function isOnline(int $minutes = 5): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes($minutes));
    }
}
