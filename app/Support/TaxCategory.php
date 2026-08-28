<?php

namespace App\Support;

final class TaxCategory
{
    public const TAXABLE_10 = '課税10%';

    public const REDUCED_8 = '軽減8%';

    public const EXEMPT = '非課税';

    public const OUT_OF_SCOPE = '不課税';

    public const ZERO_RATED = '免税';

    public const VALUES = [
        self::TAXABLE_10,
        self::REDUCED_8,
        self::EXEMPT,
        self::OUT_OF_SCOPE,
        self::ZERO_RATED,
    ];
}
