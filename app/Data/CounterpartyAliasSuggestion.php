<?php

namespace App\Data;

use App\Models\Counterparty;

class CounterpartyAliasSuggestion
{
    public const CONFIDENCE_EXACT = 'exact';

    public const CONFIDENCE_CROSS_SOURCE = 'cross_source';

    public function __construct(
        public readonly Counterparty $counterparty,
        public readonly string $confidence,
        public readonly string $matchedSource,
    ) {}

    public function isExact(): bool
    {
        return $this->confidence === self::CONFIDENCE_EXACT;
    }
}
