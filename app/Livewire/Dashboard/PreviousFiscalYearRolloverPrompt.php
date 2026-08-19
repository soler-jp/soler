<?php

namespace App\Livewire\Dashboard;

use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\User;
use App\Services\FiscalYearRollover;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Livewire\Component;
use LogicException;

class PreviousFiscalYearRolloverPrompt extends Component
{
    public int $businessUnitId;

    public int $previousFiscalYearId;

    public int $currentFiscalYearId;

    public int $previousYear;

    public int $currentYear;

    public bool $previousFiscalYearClosed = false;

    public bool $showConfirmation = false;

    public ?string $errorMessage = null;

    /**
     * @var array{
     *     next_year: int|null,
     *     current_profit: int,
     *     general_opening_entries: array<int, array{account_name: string, sub_account_name: string, amount: int, type: 'debit'|'credit'}>,
     *     fixed_asset_opening_entries: array<int, array{fixed_asset_id: int, account_name: string, sub_account_name: string, amount: int}>,
     *     capital_entry: array{account_name: string, sub_account_name: string, amount: int, type: 'debit'|'credit'}|null
     * }
     */
    public array $rolloverPreview = [
        'next_year' => null,
        'current_profit' => 0,
        'general_opening_entries' => [],
        'fixed_asset_opening_entries' => [],
        'capital_entry' => null,
    ];

    public function mount(BusinessUnit $businessUnit): void
    {
        $currentFiscalYear = $businessUnit->currentFiscalYear;

        if ($currentFiscalYear === null) {
            throw new LogicException('PreviousFiscalYearRolloverPrompt は current fiscal year が設定されている事業体でのみ利用できます。');
        }

        $previousFiscalYear = $businessUnit->fiscalYears()
            ->where('year', $currentFiscalYear->year - 1)
            ->first();

        if (! $previousFiscalYear instanceof FiscalYear) {
            throw new LogicException('PreviousFiscalYearRolloverPrompt は前年度が存在する事業体でのみ利用できます。');
        }

        $this->businessUnitId = $businessUnit->id;
        $this->previousFiscalYearId = $previousFiscalYear->id;
        $this->currentFiscalYearId = $currentFiscalYear->id;
        $this->previousYear = $previousFiscalYear->year;
        $this->currentYear = $currentFiscalYear->year;
        $this->previousFiscalYearClosed = (bool) $previousFiscalYear->is_closed;
        $this->rolloverPreview = $previousFiscalYear->calculateRolloverData();
    }

    public function openConfirmation(): void
    {
        $this->errorMessage = null;
        $this->refreshPreviousFiscalYearState();

        if (! $this->previousFiscalYearClosed) {
            return;
        }

        $this->showConfirmation = true;
    }

    public function closeConfirmation(): void
    {
        $this->showConfirmation = false;
    }

    public function switchToPreviousAndClose(): mixed
    {
        $this->errorMessage = null;

        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('PreviousFiscalYearRolloverPrompt は認証済みユーザーからのみ利用できます。');
        }

        $businessUnit = BusinessUnit::query()->findOrFail($this->businessUnitId);
        $previousFiscalYear = $businessUnit->fiscalYears()->findOrFail($this->previousFiscalYearId);

        try {
            $businessUnit->activateFiscalYear($previousFiscalYear, $user);
        } catch (AuthorizationException|InvalidArgumentException $exception) {
            $this->errorMessage = $exception->getMessage();

            return null;
        }

        return $this->redirect(route('fiscal-years.index'), navigate: false);
    }

    public function start(): mixed
    {
        $this->errorMessage = null;

        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('PreviousFiscalYearRolloverPrompt は認証済みユーザーからのみ利用できます。');
        }

        $businessUnit = BusinessUnit::query()->findOrFail($this->businessUnitId);
        $currentFiscalYear = $businessUnit->fiscalYears()->findOrFail($this->currentFiscalYearId);
        $previousFiscalYear = $this->refreshPreviousFiscalYearState($businessUnit);

        if (! $previousFiscalYear->is_closed) {
            $this->errorMessage = __(
                'previous_fiscal_year_rollover_prompt.not_closed',
                ['year' => $this->previousYear]
            );

            return null;
        }

        if ($previousFiscalYear->rollover_at !== null) {
            $this->errorMessage = __('previous_fiscal_year_rollover_prompt.already_loaded');

            return null;
        }

        try {
            app(FiscalYearRollover::class)->rollover($previousFiscalYear, $currentFiscalYear, $user);
        } catch (AuthorizationException|DomainException|InvalidArgumentException $exception) {
            $this->errorMessage = $exception->getMessage();

            return null;
        }

        session()->flash(
            'dashboard_message',
            __('previous_fiscal_year_rollover_prompt.completed', [
                'previous_year' => $this->previousYear,
                'current_year' => $this->currentYear,
            ])
        );

        return $this->redirect(route('dashboard'), navigate: false);
    }

    public function render()
    {
        return view('livewire.dashboard.previous-fiscal-year-rollover-prompt', [
            'rolloverDebitTotal' => $this->rolloverEntriesForPreview()
                ->where('type', 'debit')
                ->sum('amount'),
            'rolloverCreditTotal' => $this->rolloverEntriesForPreview()
                ->where('type', 'credit')
                ->sum('amount'),
        ]);
    }

    /**
     * @return Collection<int, array{account_name: string, sub_account_name: string, amount: int, type: 'debit'|'credit'}>
     */
    private function rolloverEntriesForPreview(): Collection
    {
        $entries = collect($this->rolloverPreview['general_opening_entries']);

        foreach ($this->rolloverPreview['fixed_asset_opening_entries'] as $entry) {
            $entries->push([
                'account_name' => $entry['account_name'],
                'sub_account_name' => $entry['sub_account_name'],
                'amount' => $entry['amount'],
                'type' => 'debit',
            ]);
        }

        if ($this->rolloverPreview['capital_entry'] !== null) {
            $entries->push($this->rolloverPreview['capital_entry']);
        }

        // fixed_asset 分の元入金 credit は general 側の capital_entry に含まれないので、
        // preview 表示上のバランスを揃えるためにここで補う。
        $fixedAssetDebitTotal = collect($this->rolloverPreview['fixed_asset_opening_entries'])
            ->sum('amount');

        if ($fixedAssetDebitTotal > 0) {
            $entries->push([
                'account_name' => '元入金',
                'sub_account_name' => '元入金',
                'amount' => $fixedAssetDebitTotal,
                'type' => 'credit',
            ]);
        }

        return $entries;
    }

    private function refreshPreviousFiscalYearState(?BusinessUnit $businessUnit = null): FiscalYear
    {
        $businessUnit ??= BusinessUnit::query()->findOrFail($this->businessUnitId);

        $previousFiscalYear = $businessUnit->fiscalYears()->findOrFail($this->previousFiscalYearId);

        $this->previousFiscalYearClosed = (bool) $previousFiscalYear->is_closed;
        $this->rolloverPreview = $previousFiscalYear->calculateRolloverData();

        return $previousFiscalYear;
    }
}
