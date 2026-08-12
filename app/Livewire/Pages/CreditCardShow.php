<?php

namespace App\Livewire\Pages;

use App\Models\CreditCard;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;

class CreditCardShow extends Component
{
    public CreditCard $creditCard;

    public ?int $activeStatementId = null;

    public function mount(CreditCard $creditCard): void
    {
        abort_unless($creditCard->business_unit_id === auth()->user()->selectedBusinessUnitOrFail()->id, 404);

        $this->creditCard = $creditCard;
        $this->activeStatementId = $this->statements()->first()?->id;
    }

    public function selectStatement(int $statementId): void
    {
        if (! $this->creditCard->statements()->whereKey($statementId)->exists()) {
            return;
        }

        $this->activeStatementId = $statementId;
    }

    public function render(): View
    {
        $statements = $this->statements();
        $statementTabs = $statements->map(fn (CreditCardStatement $statement): array => [
            'id' => $statement->id,
            'label' => $this->statementMonthLabel($statement),
            'status_label' => $this->statementStatusLabel($statement),
            'line_count' => $this->activeLineCount($statement),
            'unreviewed_count' => $this->unreviewedCount($statement),
        ]);
        $activeStatement = $statements->firstWhere('id', $this->activeStatementId);
        $activeStatementTab = collect($statementTabs)->firstWhere('id', $this->activeStatementId);

        return view('livewire.pages.credit-card-show', [
            'statementTabs' => $statementTabs->all(),
            'activeStatement' => $activeStatement,
            'summary' => $activeStatement instanceof CreditCardStatement
                ? $this->statementSummary($activeStatement, $activeStatementTab)
                : null,
            'lines' => $activeStatement instanceof CreditCardStatement
                ? $this->statementLines($activeStatement)
                : [],
            'parserLabel' => __('credit_cards.parser_labels.'.$this->creditCard->parser_key),
            'ownershipLabel' => __('credit_cards.ownership_types.'.$this->creditCard->ownership_type),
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
     * @return array{
     *     period: string,
     *     billed_on: string,
     *     paid_on: string,
     *     total_amount: string,
     *     line_count: int,
     *     unreviewed_count: int,
     *     imported_at: string
     * }
     */
    private function statementSummary(CreditCardStatement $statement, ?array $statementTab): array
    {
        return [
            'period' => $this->dateRangeLabel($statement),
            'billed_on' => $statement->billed_on?->format('Y-m-d') ?? '-',
            'paid_on' => $statement->paid_on?->format('Y-m-d') ?? '-',
            'total_amount' => number_format($statement->total_amount).'円',
            'line_count' => $statementTab['line_count'] ?? $this->activeLineCount($statement),
            'unreviewed_count' => $statementTab['unreviewed_count'] ?? $this->unreviewedCount($statement),
            'imported_at' => $statement->imported_at?->format('Y-m-d H:i') ?? '-',
        ];
    }

    /**
     * @return array<int, array{key: string, used_on: string, merchant_name: string, description: string, amount: string, status_label: string}>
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
                'merchant_name' => $line->merchant_name ?: __('credit_cards.show.no_merchant'),
                'description' => $line->description ?: __('credit_cards.show.no_description'),
                'amount' => number_format($line->amount).'円',
                'status_label' => __('credit_cards.line_statuses.'.$line->status),
            ])
            ->values()
            ->all();
    }

    private function statementMonthLabel(CreditCardStatement $statement): string
    {
        return sprintf('%d年%d月', $statement->statement_year, $statement->statement_month);
    }

    private function statementStatusLabel(CreditCardStatement $statement): string
    {
        return __('credit_cards.statement_statuses.'.$statement->computed_status);
    }

    private function unreviewedCount(CreditCardStatement $statement): int
    {
        return $statement->lines
            ->where('is_active', true)
            ->where('status', CreditCardStatementLine::STATUS_UNREVIEWED)
            ->count();
    }

    private function activeLineCount(CreditCardStatement $statement): int
    {
        return $statement->lines
            ->where('is_active', true)
            ->count();
    }

    private function dateRangeLabel(CreditCardStatement $statement): string
    {
        if ($statement->period_start_on === null || $statement->period_end_on === null) {
            return '-';
        }

        return $statement->period_start_on->format('Y-m-d').' - '.$statement->period_end_on->format('Y-m-d');
    }
}
