<?php

namespace App\Services\CreditCardImport;

use App\Data\ParsedCreditCardStatement;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class RakutenCreditCardCsvParser extends AbstractCreditCardCsvParser
{
    public function key(): string
    {
        return 'rakuten_csv_v1';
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
        $header = $rows[0] ?? [];

        if (($header[0] ?? null) !== '利用日') {
            throw new InvalidArgumentException('Unsupported Rakuten CSV header.');
        }

        $lines = [];
        $occurrences = [];
        $statementMonth = null;
        $usedDates = [];
        $totalAmount = 0;

        foreach (array_slice($rows, 1) as $row) {
            $usedOn = $this->parseRakutenUsedOn(
                $row[0] ?? null,
                $overrides['statement_year'] ?? null,
                $overrides['statement_month'] ?? $statementMonth,
            );

            if ($usedOn === null) {
                continue;
            }

            $merchantName = $this->normalizeText($row[1] ?? '');
            $amount = $this->parseAmount($row[4] ?? null);
            $billedAmount = $this->parseAmount($row[9] ?? null) ?? $amount;
            $paymentMonth = $this->parseStatementMonth($row[7] ?? null);

            if ($statementMonth === null) {
                $statementMonth = $paymentMonth['month'] ?? null;
            }

            if ($merchantName === '' || $amount === null) {
                throw new InvalidArgumentException('Failed to parse Rakuten statement line.');
            }

            $usedDates[] = $usedOn;
            $totalAmount += $billedAmount;

            $lines[] = $this->buildLine(
                lineNumber: count($lines) + 1,
                usedOn: $usedOn,
                merchantName: $merchantName,
                description: $merchantName,
                amount: $amount,
                occurrence: $this->nextOccurrence($usedOn, $merchantName, $amount, $occurrences),
                rawPayload: [
                    'source' => 'rakuten_csv_v1',
                    'row' => $row,
                ],
            );
        }

        $statementMonth = $this->resolveStatementMonth($statementMonth, $overrides['statement_month'] ?? null, $this->key());
        $statementMonth = $this->requireStatementMonth($statementMonth, $this->key());
        $statementYear = $this->resolveStatementYear(
            $this->inferStatementYearFromUsedDates($statementMonth, $usedDates),
            $overrides['statement_year'] ?? null,
            $this->key(),
        );

        return new ParsedCreditCardStatement(
            statementYear: $this->requireStatementYear($statementYear, $this->key()),
            statementMonth: $statementMonth,
            periodStartOn: $overrides['period_start_on'] ?? null,
            periodEndOn: $overrides['period_end_on'] ?? null,
            billedOn: $overrides['billed_on'] ?? null,
            paidOn: $overrides['paid_on'] ?? null,
            totalAmount: $totalAmount,
            lines: $this->requireParsedLines($lines, $this->key()),
        );
    }

    protected function parseRakutenUsedOn(?string $value, ?int $statementYearOverride, ?int $statementMonthOverride): ?string
    {
        $usedOn = $this->parseDate($value);

        if ($usedOn !== null) {
            return $usedOn;
        }

        $normalized = $this->normalizeText($value);

        if ($statementYearOverride === null
            || $statementMonthOverride === null
            || preg_match('/^(?<month>\d{1,2})\/(?<day>\d{1,2})$/', $normalized, $matches) !== 1) {
            return null;
        }

        $usedMonth = (int) $matches['month'];
        $usedDay = (int) $matches['day'];
        $usedYear = $usedMonth > $statementMonthOverride
            ? $statementYearOverride - 1
            : $statementYearOverride;

        return CarbonImmutable::create($usedYear, $usedMonth, $usedDay)->format('Y-m-d');
    }
}
