<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CountryRequestLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'country_code',
        'ip_address',
        'method',
        'path',
        'user_agent',
        'referer',
        'accept_language',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn ($log) => $log->created_at ??= now());
    }
}
