<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\McpAccessTokenFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class McpAccessToken extends Model
{
    public const PLAIN_TEXT_PREFIX = 'soler_mcp_';

    public const CURRENT_REQUEST_ATTRIBUTE = 'mcp_access_token';

    /** @use HasFactory<McpAccessTokenFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'business_unit_id',
        'name',
        'token',
        'scope_years',
        'expires_at',
        'revoked_at',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'scope_years' => 'array',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    /**
     * @param  array<int, int>|null  $scopeYears
     * @return array{token: self, plainTextToken: string}
     */
    public static function issue(
        User $user,
        BusinessUnit $businessUnit,
        string $name,
        ?array $scopeYears,
        ?CarbonInterface $expiresAt,
    ): array {
        if (! $businessUnit->canAccess($user)) {
            throw new AuthorizationException('所属していない事業体のアクセストークンは発行できません。');
        }

        $plainTextToken = self::PLAIN_TEXT_PREFIX.Str::random(48);

        $token = $user->mcpAccessTokens()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => $name,
            'token' => hash('sha256', $plainTextToken),
            'scope_years' => $scopeYears,
            'expires_at' => $expiresAt,
        ]);

        return ['token' => $token, 'plainTextToken' => $plainTextToken];
    }

    public static function findUsableByPlainTextToken(string $plainTextToken): ?self
    {
        $token = self::query()
            ->with(['user', 'businessUnit'])
            ->where('token', hash('sha256', $plainTextToken))
            ->first();

        return $token?->isUsable() ? $token : null;
    }

    public static function current(): ?self
    {
        $request = request();

        if (! $request instanceof Request) {
            return null;
        }

        $token = $request->attributes->get(self::CURRENT_REQUEST_ATTRIBUTE);

        return $token instanceof self ? $token : null;
    }

    public function isUsable(): bool
    {
        if ($this->revoked_at !== null) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    public function allowsYear(int $year): bool
    {
        return $this->scope_years === null || in_array($year, $this->scope_years, true);
    }

    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now()])->save();
    }
}
