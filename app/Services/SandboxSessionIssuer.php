<?php

namespace App\Services;

use App\Concerns\SkipActorGuard;
use App\Exceptions\SandboxIssueException;
use App\Models\SandboxSession;
use App\Models\User;
use App\Sandbox\SandboxSeederRegistry;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[SkipActorGuard('Sandbox 発行は未認証の公開導線で行う。BusinessUnit actor ガードの対象外。')]
class SandboxSessionIssuer
{
    public function __construct(
        private SandboxSeederRegistry $registry,
    ) {}

    public function issue(string $seedType, string $issuedIp): SandboxSession
    {
        if (! $this->registry->has($seedType)) {
            throw SandboxIssueException::invalidSeedType();
        }

        try {
            /** @var SandboxSession */
            return Cache::lock('sandbox:issue', 10)->block(5, function () use ($seedType, $issuedIp): SandboxSession {
                return DB::transaction(function () use ($seedType, $issuedIp): SandboxSession {
                    $this->guardLimits($issuedIp);

                    $user = new User;
                    $user->forceFill([
                        'name' => __('sandbox.user_name'),
                        'email' => sprintf('sandbox+%s@example.test', Str::lower((string) Str::ulid())),
                        'email_verified_at' => now(),
                        'password' => Str::random(64),
                    ])->save();

                    $this->registry->run($seedType, $user);

                    return SandboxSession::query()->create([
                        'token' => bin2hex(random_bytes(32)),
                        'user_id' => $user->id,
                        'seed_type' => $seedType,
                        'issued_ip' => $issuedIp,
                        'expires_at' => now()->addHours((int) config('sandbox.session_lifetime_hours')),
                    ]);
                }, attempts: 3);
            });
        } catch (LockTimeoutException) {
            throw SandboxIssueException::temporarilyUnavailable();
        }
    }

    /**
     * @return array{can_issue: bool, reason: ?string}
     */
    public function availabilityFor(string $issuedIp): array
    {
        $exception = $this->evaluateLimits($issuedIp);

        return [
            'can_issue' => $exception === null,
            'reason' => $exception?->getMessage(),
        ];
    }

    private function guardLimits(string $issuedIp): void
    {
        $exception = $this->evaluateLimits($issuedIp);

        if ($exception !== null) {
            throw $exception;
        }
    }

    private function evaluateLimits(string $issuedIp): ?SandboxIssueException
    {
        $now = now();
        $limits = config('sandbox.limits');
        // 日次カウントは app タイムゾーンの「今日 00:00:00」以降で範囲比較する。
        // whereDate() は MySQL の DATE() が DB session TZ で評価されるため、
        // app TZ と DB session TZ が異なると境界日で miscount する。
        $startOfToday = $now->copy()->startOfDay();

        if (SandboxSession::query()->active()->count() >= $limits['active_sessions']) {
            return SandboxIssueException::activeSessionsLimitReached();
        }

        if (SandboxSession::query()->where('created_at', '>=', $startOfToday)->count() >= $limits['daily_issues']) {
            return SandboxIssueException::dailyIssueLimitReached();
        }

        if (SandboxSession::query()->active()->where('issued_ip', $issuedIp)->count() >= $limits['active_sessions_per_ip']) {
            return SandboxIssueException::activeSessionsPerIpLimitReached();
        }

        if (SandboxSession::query()
            ->where('issued_ip', $issuedIp)
            ->where('created_at', '>=', $now->copy()->subDay())
            ->count() >= $limits['issues_per_ip_per_day']) {
            return SandboxIssueException::issuesPerIpPerDayLimitReached();
        }

        return null;
    }
}
