<?php

namespace App\Services\CreditCardImport;

use InvalidArgumentException;

class UnsupportedCreditCardCsvFormatException extends InvalidArgumentException
{
    public static function undetectable(): self
    {
        return new self(__('credit_cards.import_exceptions.unsupported_csv'));
    }

    public static function noImportableLines(string $parserKey): self
    {
        return new self(__('credit_cards.import_exceptions.no_importable_lines', [
            'parser' => $parserKey,
        ]));
    }
}
