<?php

namespace App\Services\CreditCardImport;

use App\Data\ParsedCreditCardStatement;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class OricoCreditCardCsvParser extends AbstractCreditCardCsvParser
{
    public function key(): string
    {
        return 'orico_csv_v1';
    }

    /**
     * @param  array{
     *     statement_year?: int,
     *     statement_month?: int,
     *     billed_on?: string,
     *     paid_on?: string,
     *     period_start_on?: string,
     *     period_end_on?: string
     * }  $overrides
     */
    public function parse(string $csvContents, array $overrides = []): ParsedCreditCardStatement
    {
        $rows = $this->csvRows($csvContents);
        $billedOn = $this->parseDate($this->findFirstValue($rows, 'お支払日'));
        $billedAt = $billedOn !== null ? new CarbonImmutable($billedOn) : null;

        $statementYear = $this->resolveStatementYear($billedAt?->year, $overrides['statement_year'] ?? null, $this->key());
        $statementMonth = $this->resolveStatementMonth($billedAt?->month, $overrides['statement_month'] ?? null, $this->key());
        $totalAmount = $this->parseAmount($this->findFirstValue($rows, 'ご請求総額'));
        $lastFour = $this->extractLastFour($rows);

        $lines = [];
        $occurrences = [];
        $detailStarted = false;

        foreach ($rows as $row) {
            if (($row[0] ?? null) === 'ご利用日' && ($row[1] ?? null) === 'ご利用先など') {
                $detailStarted = true;

                continue;
            }

            if (! $detailStarted) {
                continue;
            }

            $usedOn = $this->parseDate($row[0] ?? null);

            if ($usedOn === null) {
                if (($row[0] ?? '') !== '') {
                    break;
                }

                continue;
            }

            $merchantName = $this->normalizeText($row[1] ?? '');
            $amount = $this->parseAmount($row[8] ?? null);

            if ($merchantName === '' || $amount === null) {
                throw new InvalidArgumentException('Failed to parse ORICO statement line.');
            }

            $lines[] = $this->buildLine(
                lineNumber: count($lines) + 1,
                usedOn: $usedOn,
                merchantName: $merchantName,
                description: $merchantName,
                amount: $amount,
                occurrence: $this->nextOccurrence($usedOn, $merchantName, $amount, $occurrences),
                rawPayload: [
                    'source' => 'orico_csv_v1',
                    'row' => $row,
                ],
            );
        }

        return new ParsedCreditCardStatement(
            statementYear: $this->requireStatementYear($statementYear, $this->key()),
            statementMonth: $this->requireStatementMonth($statementMonth, $this->key()),
            periodStartOn: $overrides['period_start_on'] ?? null,
            periodEndOn: $overrides['period_end_on'] ?? null,
            billedOn: $overrides['billed_on'] ?? $billedOn,
            paidOn: $overrides['paid_on'] ?? null,
            totalAmount: $totalAmount,
            lines: $this->requireParsedLines($lines, $this->key()),
            lastFour: $lastFour,
        );
    }

    /**
     * Orico のCSVは2行目に「カード会員番号,****-****-****-XXXX」の形で会員番号を持つ。
     * ラベル文字列はSJISで書かれることもあるため、値のパターンで検出する。
     *
     * @param  array<int, array<int, string>>  $rows
     */
    private function extractLastFour(array $rows): ?string
    {
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                if (preg_match('/\*{2,}\D*(\d{4})\s*$/', (string) $cell, $matches) === 1) {
                    return $matches[1];
                }
            }
        }

        return null;
    }
}
