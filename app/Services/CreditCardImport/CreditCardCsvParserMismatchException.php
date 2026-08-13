<?php

namespace App\Services\CreditCardImport;

use InvalidArgumentException;

class CreditCardCsvParserMismatchException extends InvalidArgumentException
{
    public static function detected(string $parserKey): self
    {
        return new self(sprintf(
            'カード設定のCSV形式と一致しません。渡された形式は %s 形式です。',
            $parserKey,
        ));
    }
}
