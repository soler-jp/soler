<?php

namespace App\Services\CreditCardImport;

use InvalidArgumentException;

class CreditCardCsvParserMismatchException extends InvalidArgumentException
{
    public static function detected(string $parserKey): self
    {
        return new self(__('credit_cards.import_exceptions.parser_mismatch_detected', [
            'parser' => $parserKey,
        ]));
    }
}
