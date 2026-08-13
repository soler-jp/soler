<?php

namespace App\Services\CreditCardImport;

use InvalidArgumentException;

class CreditCardLastFourMismatchException extends InvalidArgumentException
{
    public static function detected(string $expected, string $actual): self
    {
        return new self(__('credit_cards.import_exceptions.last_four_mismatch', [
            'expected' => $expected,
            'actual' => $actual,
        ]));
    }
}
