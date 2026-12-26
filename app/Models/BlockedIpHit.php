<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BlockedIpHit extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'blocked_ip_id',
        'path',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function blockedIp()
    {
        return $this->belongsTo(BlockedIp::class);
    }

    protected static function booted(): void
    {
        static::creating(fn ($hit) => $hit->created_at ??= now());
    }
}
