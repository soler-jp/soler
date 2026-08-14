<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SandboxSession extends Model
{
    public const SESSION_TOKEN_KEY = 'sandbox_session_token';

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'token',
        'user_id',
        'seed_type',
        'issued_ip',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function remainingSeconds(): int
    {
        // Carbon 3 の diffInSeconds は float を返すため、明示的に int にキャストする。
        return (int) max(0, now()->diffInSeconds($this->expires_at, false));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('expires_at', '>', now());
    }
}
