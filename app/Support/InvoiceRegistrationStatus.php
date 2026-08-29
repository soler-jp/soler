<?php

namespace App\Support;

final class InvoiceRegistrationStatus
{
    public const REGISTERED = 'registered';

    public const NOT_REGISTERED = 'not_registered';

    public const UNKNOWN = 'unknown';

    public const VALUES = [
        self::REGISTERED,
        self::NOT_REGISTERED,
        self::UNKNOWN,
    ];

    private function __construct() {}
}
