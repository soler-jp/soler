<?php

namespace App\Livewire\Pages;

use App\Models\BusinessUnit;
use App\Models\CreditCard;
use App\Models\CreditCardStatement;
use App\Models\FiscalYear;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;

class CreditCardIndex extends Component
{
    public function render(): View
    {
        $businessUnit = $this->selectedBusinessUnit();
        $fiscalYearMonths = $this->fiscalYearMonths($businessUnit->currentFiscalYear);

        return view('livewire.pages.credit-card-index', [
            'cards' => $this->cards($businessUnit, $fiscalYearMonths),
            'monthHeaders' => $this->monthHeaders($fiscalYearMonths),
        ]);
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     ownership_label: string,
     *     detail_url: string,
     *     month_statuses: array<int, array{key: string, label: string, is_imported: bool}>
     * }>
     */
    private function cards(BusinessUnit $businessUnit, array $fiscalYearMonths): array
    {
        return $businessUnit
            ->creditCards()
            ->where('is_active', true)
            ->with([
                'statements' => fn ($query) => $query
                    ->orderByDesc('statement_year')
                    ->orderByDesc('statement_month'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (CreditCard $creditCard): array => $this->buildCardRow($creditCard, $fiscalYearMonths))
            ->all();
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     ownership_label: string,
     *     detail_url: string,
     *     month_statuses: array<int, array{key: string, label: string, is_imported: bool}>
     * }
     */
    private function buildCardRow(CreditCard $creditCard, array $fiscalYearMonths): array
    {
        /** @var Collection<string, bool> $statementMonthKeys */
        $statementMonthKeys = $creditCard->statements
            ->mapWithKeys(fn (CreditCardStatement $statement): array => [
                $this->statementMonthKey($statement->statement_year, $statement->statement_month) => true,
            ]);

        return [
            'id' => $creditCard->id,
            'name' => $creditCard->name,
            'ownership_label' => $this->ownershipLabel($creditCard),
            'detail_url' => route('credit-cards.show', $creditCard),
            'month_statuses' => collect($fiscalYearMonths)
                ->map(fn (CarbonImmutable $month): array => [
                    'key' => $this->statementMonthKey((int) $month->format('Y'), (int) $month->format('n')),
                    'label' => $month->isoFormat('M月'),
                    'is_imported' => $statementMonthKeys->has(
                        $this->statementMonthKey((int) $month->format('Y'), (int) $month->format('n'))
                    ),
                ])
                ->all(),
        ];
    }

    private function selectedBusinessUnit(): BusinessUnit
    {
        return auth()->user()->selectedBusinessUnitOrFail();
    }

    private function ownershipLabel(CreditCard $creditCard): string
    {
        return __('credit_cards.ownership_types.'.$creditCard->ownership_type);
    }

    /**
     * @return array<int, string>
     */
    private function monthHeaders(array $fiscalYearMonths): array
    {
        return collect($fiscalYearMonths)
            ->map(fn (CarbonImmutable $month): string => $month->isoFormat('M月'))
            ->all();
    }

    /**
     * @return array<int, CarbonImmutable>
     */
    private function fiscalYearMonths(?FiscalYear $fiscalYear): array
    {
        if (! $fiscalYear instanceof FiscalYear || $fiscalYear->start_date === null || $fiscalYear->end_date === null) {
            return [];
        }

        $months = [];
        $cursor = CarbonImmutable::parse($fiscalYear->start_date)->startOfMonth();
        $end = CarbonImmutable::parse($fiscalYear->end_date)->startOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $months[] = $cursor;
            $cursor = $cursor->addMonth();
        }

        return $months;
    }

    private function statementMonthKey(int $year, int $month): string
    {
        return sprintf('%04d-%02d', $year, $month);
    }
}
