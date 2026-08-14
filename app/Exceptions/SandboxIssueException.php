<?php

namespace App\Exceptions;

use RuntimeException;

class SandboxIssueException extends RuntimeException
{
    public static function invalidSeedType(): self
    {
        return new self(__('sandbox.errors.invalid_seed_type'));
    }

    public static function activeSessionsLimitReached(): self
    {
        return new self(__('sandbox.errors.active_sessions_limit_reached'));
    }

    public static function dailyIssueLimitReached(): self
    {
        return new self(__('sandbox.errors.daily_issue_limit_reached'));
    }

    public static function activeSessionsPerIpLimitReached(): self
    {
        return new self(__('sandbox.errors.active_sessions_per_ip_limit_reached'));
    }

    public static function issuesPerIpPerDayLimitReached(): self
    {
        return new self(__('sandbox.errors.issues_per_ip_per_day_limit_reached'));
    }

    public static function temporarilyUnavailable(): self
    {
        return new self(__('sandbox.errors.temporarily_unavailable'));
    }
}
