<?php

namespace App\Livewire\Pages;

use App\Models\CreditCard;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use App\Models\FiscalYear;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;

class CreditCardShow extends Component
{
    public CreditCard $creditCard;

    public ?string $activeYearKey = null;

    public ?int $activeStatementId = null;

    public function mount(CreditCard $creditCard, ?int $preferredStatementId = null): void
    {
        $businessUnit = auth()->user()->selectedBusinessUnitOrFail();

        abort_unless($creditCard->business_unit_id === $businessUnit->id, 404);

        $this->creditCard = $creditCard;
        $statements = $this->statements();
        $preferredStatement = is_int($preferredStatementId)
            ? $statements->firstWhere('id', $preferredStatementId)
            : null;
        $latestStatement = $preferredStatement instanceof CreditCardStatement ? $preferredStatement : $statements->first();

        $this->activeStatementId = $latestStatement?->id;
        $this->activeYearKey = $this->defaultYearKey($latestStatement);
        $this->syncActiveStatementForYear($statements);
    }

    public function selectStatement(int $statementId): void
    {
        /** @var CreditCardStatement|null $statement */
        $statement = $this->creditCard->statements()->find($statementId);

        if (! $statement instanceof CreditCardStatement) {
            return;
        }

        $this->activeStatementId = $statement->id;
        $this->activeYearKey = $this->yearOptionForStatement($statement)['key'] ?? $this->activeYearKey;
    }

    public function selectYear(string $yearKey): void
    {
        if (! $this->yearOptions()->contains(fn (array $yearOption): bool => $yearOption['key'] === $yearKey)) {
            return;
        }

        $this->activeYearKey = $yearKey;
        $this->syncActiveStatementForYear();
    }

    public function selectPreviousYear(): void
    {
        $yearKeys = $this->yearOptions()->pluck('key')->values();
        $currentIndex = $yearKeys->search($this->activeYearKey);

        if (! is_int($currentIndex) || ! $yearKeys->has($currentIndex + 1)) {
            return;
        }

        $this->selectYear((string) $yearKeys[$currentIndex + 1]);
    }

    public function selectNextYear(): void
    {
        $yearKeys = $this->yearOptions()->pluck('key')->values();
        $currentIndex = $yearKeys->search($this->activeYearKey);

        if (! is_int($currentIndex) || $currentIndex === 0) {
            return;
        }

        $this->selectYear((string) $yearKeys[$currentIndex - 1]);
    }

    public function render(): View
    {
        $statements = $this->statements();
        $yearOptions = $this->yearOptions();
        $yearKeys = $yearOptions->pluck('key')->values();
        $activeYear = $yearOptions->firstWhere('key', $this->activeYearKey);
        $activeYearIndex = is_array($activeYear)
            ? $yearKeys->search($activeYear['key'])
            : false;
        $statementTabs = collect($this->yearMonths($activeYear))
            ->map(function (CarbonImmutable $month) use ($statements): array {
                $statement = $statements->first(fn (CreditCardStatement $candidate): bool => $candidate->statement_year === (int) $month->format('Y')
                    && $candidate->statement_month === (int) $month->format('n'));

                return [
                    'id' => $statement?->id,
                    'label' => $month->isoFormat('M月'),
                    'is_available' => $statement instanceof CreditCardStatement,
                    'line_count' => $statement instanceof CreditCardStatement ? $this->activeLineCount($statement) : 0,
                ];
            });
        $activeStatement = $statements->firstWhere('id', $this->activeStatementId);

        return view('livewire.pages.credit-card-show', [
            'activeYearLabel' => $activeYear['label'] ?? null,
            'hasAnyStatements' => $statements->isNotEmpty(),
            'hasPreviousYear' => is_int($activeYearIndex) && $yearKeys->has($activeYearIndex + 1),
            'hasNextYear' => is_int($activeYearIndex) && $activeYearIndex > 0,
            'statementTabs' => $statementTabs->all(),
            'activeStatement' => $activeStatement,
            'lines' => $activeStatement instanceof CreditCardStatement
                ? $this->statementLines($activeStatement)
                : [],
        ]);
    }

    /**
     * @return Collection<int, CreditCardStatement>
     */
    private function statements(): Collection
    {
        return $this->creditCard->statements()
            ->with('lines')
            ->orderByDesc('statement_year')
            ->orderByDesc('statement_month')
            ->get();
    }

    /**
     * @return array<int, array{key: string, used_on: string, description: string, amount: string, status_label: string}>
     */
    private function statementLines(CreditCardStatement $statement): array
    {
        return $statement->lines
            ->where('is_active', true)
            ->sortBy([
                ['used_on', 'desc'],
                ['line_number', 'desc'],
            ])
            ->map(fn (CreditCardStatementLine $line): array => [
                'key' => (string) $line->id,
                'used_on' => $line->used_on?->format('Y-m-d') ?? '-',
                'description' => $line->description ?: $line->merchant_name ?: __('credit_cards.show.no_description'),
                'amount' => number_format($line->amount).'円',
                'status_label' => __('credit_cards.line_statuses.'.$line->status),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, CarbonImmutable>
     */
    private function yearMonths(?array $activeYear): array
    {
        if (! is_array($activeYear)) {
            return [];
        }

        $months = [];
        $cursor = CarbonImmutable::parse($activeYear['start_date'])->startOfMonth();
        $end = CarbonImmutable::parse($activeYear['end_date'])->startOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $months[] = $cursor;
            $cursor = $cursor->addMonth();
        }

        return $months;
    }

    /**
     * @return Collection<int, FiscalYear>
     */
    private function fiscalYears(): Collection
    {
        return auth()->user()->selectedBusinessUnitOrFail()
            ->fiscalYears()
            ->orderByDesc('year')
            ->get();
    }

    /**
     * @return Collection<int, array{key: string, label: string, start_date: string, end_date: string, sort_year: int}>
     */
    private function yearOptions(): Collection
    {
        $fiscalYearOptions = $this->fiscalYears()
            ->filter(fn (FiscalYear $fiscalYear): bool => $fiscalYear->start_date !== null && $fiscalYear->end_date !== null)
            ->map(fn (FiscalYear $fiscalYear): array => [
                'key' => 'fiscal-year:'.$fiscalYear->id,
                'label' => $fiscalYear->year.'年度',
                'start_date' => (string) $fiscalYear->start_date,
                'end_date' => (string) $fiscalYear->end_date,
                'sort_year' => $fiscalYear->year,
            ]);

        $coveredStatementYears = $fiscalYearOptions
            ->flatMap(function (array $yearOption): array {
                $years = [];
                $cursor = CarbonImmutable::parse($yearOption['start_date'])->startOfMonth();
                $end = CarbonImmutable::parse($yearOption['end_date'])->startOfMonth();

                while ($cursor->lessThanOrEqualTo($end)) {
                    $years[] = (int) $cursor->format('Y');
                    $cursor = $cursor->addMonth();
                }

                return array_values(array_unique($years));
            })
            ->unique()
            ->values();

        $statementYearOptions = $this->statements()
            ->pluck('statement_year')
            ->unique()
            ->filter(fn (int $statementYear): bool => ! $coveredStatementYears->contains($statementYear))
            ->map(fn (int $statementYear): array => [
                'key' => 'statement-year:'.$statementYear,
                'label' => $statementYear.'年',
                'start_date' => CarbonImmutable::create($statementYear, 1, 1)->toDateString(),
                'end_date' => CarbonImmutable::create($statementYear, 12, 1)->endOfMonth()->toDateString(),
                'sort_year' => $statementYear,
            ]);

        return $fiscalYearOptions
            ->concat($statementYearOptions)
            ->sortByDesc('sort_year')
            ->values();
    }

    private function defaultYearKey(?CreditCardStatement $statement): ?string
    {
        $currentFiscalYear = auth()->user()->selectedBusinessUnitOrFail()->currentFiscalYear;

        return $this->yearOptionForStatement($statement)['key']
            ?? ($currentFiscalYear instanceof FiscalYear ? 'fiscal-year:'.$currentFiscalYear->id : null)
            ?? $this->yearOptions()->first()['key']
            ?? null;
    }

    private function syncActiveStatementForYear(?Collection $statements = null): void
    {
        $statements ??= $this->statements();
        $activeYear = $this->yearOptions()->firstWhere('key', $this->activeYearKey);

        if (! is_array($activeYear)) {
            $this->activeStatementId = $statements->first()?->id;

            return;
        }

        $activeStatement = $statements->firstWhere('id', $this->activeStatementId);

        if ($activeStatement instanceof CreditCardStatement && $this->statementBelongsToYearOption($activeStatement, $activeYear)) {
            return;
        }

        $this->activeStatementId = $statements
            ->first(fn (CreditCardStatement $statement): bool => $this->statementBelongsToYearOption($statement, $activeYear))
            ?->id;
    }

    /**
     * @return array{key: string, label: string, start_date: string, end_date: string, sort_year: int}|null
     */
    private function yearOptionForStatement(?CreditCardStatement $statement): ?array
    {
        if (! $statement instanceof CreditCardStatement) {
            return null;
        }

        return $this->yearOptions()
            ->first(fn (array $yearOption): bool => $this->statementBelongsToYearOption($statement, $yearOption));
    }

    /**
     * @param  array{key: string, label: string, start_date: string, end_date: string, sort_year: int}  $yearOption
     */
    private function statementBelongsToYearOption(CreditCardStatement $statement, array $yearOption): bool
    {
        $statementMonth = CarbonImmutable::create($statement->statement_year, $statement->statement_month, 1)->startOfDay();
        $start = CarbonImmutable::parse($yearOption['start_date'])->startOfDay();
        $end = CarbonImmutable::parse($yearOption['end_date'])->endOfDay();

        return $statementMonth->betweenIncluded($start, $end);
    }

    private function activeLineCount(CreditCardStatement $statement): int
    {
        return $statement->lines
            ->where('is_active', true)
            ->count();
    }
}
