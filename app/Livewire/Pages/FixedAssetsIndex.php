<?php

namespace App\Livewire\Pages;

use App\Livewire\SolerUi\TransactionEntry\Concerns\FormatsJapaneseAmount;
use App\Models\DepreciationEntry;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Services\DepreciationService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class FixedAssetsIndex extends Component
{
    use FormatsJapaneseAmount;

    private const CATEGORY_ORDER = [
        '建物',
        '建物附属設備',
        '機械装置',
        '車両運搬具',
        '工具器具備品',
    ];

    public const CATEGORY_ALL = 'all';

    public ?int $opening_transfer_asset_id = null;

    public ?int $editing_asset_id = null;

    /**
     * @var list<int>
     */
    public array $expanded_asset_ids = [];

    public ?int $editing_entry_id = null;

    public ?int $editing_posted_ratio_asset_id = null;

    public string $active_category = self::CATEGORY_ALL;

    /**
     * @var array<int, int|string>
     */
    public array $businessUsagePercents = [];

    public $edit_opening_balance = null;

    public $edit_ordinary_amount = null;

    public $edit_special_amount = null;

    public $edit_business_usage_percent = null;

    public function mount(): void
    {
        $this->syncActiveCategory();
        $this->syncCurrentYearDepreciationInputs();
    }

    #[Computed]
    public function fixedAssets(): Collection
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();

        return $unit->fixedAssets()
            ->with([
                'account',
                'acquisitionTransaction.journalEntries.subAccount.account',
                'acquisitionTransaction.revision.journalEntries.subAccount.account',
                'depreciationEntries' => fn ($query) => $query->where('fiscal_year_id', $this->fiscalYear()->id),
            ])
            ->orderByDesc('acquisition_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function assetCategories(): array
    {
        $names = $this->fixedAssets
            ->map(fn (FixedAsset $asset): ?string => $asset->account?->name)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $ordered = [];

        foreach (self::CATEGORY_ORDER as $name) {
            if (in_array($name, $names, true)) {
                $ordered[] = $name;
            }
        }

        foreach ($names as $name) {
            if (! in_array($name, $ordered, true)) {
                $ordered[] = $name;
            }
        }

        return $ordered;
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function visibleCategoryTabs(): array
    {
        $categories = $this->assetCategories();

        if (count($categories) <= 1) {
            return $categories;
        }

        return array_merge([self::CATEGORY_ALL], $categories);
    }

    #[Computed]
    public function filteredFixedAssets(): Collection
    {
        if ($this->active_category === self::CATEGORY_ALL) {
            return $this->fixedAssets;
        }

        return $this->fixedAssets
            ->filter(fn (FixedAsset $asset): bool => $asset->account?->name === $this->active_category)
            ->values();
    }

    public function setActiveCategory(string $category): void
    {
        $categories = $this->assetCategories();

        if (count($categories) === 1) {
            $this->active_category = $categories[0];

            return;
        }

        if ($category !== self::CATEGORY_ALL && ! in_array($category, $categories, true)) {
            return;
        }

        $this->active_category = $category;
    }

    #[On('fixed-asset-created')]
    public function refreshAfterAssetCreated(): void
    {
        unset($this->fixedAssets);
        $this->syncActiveCategory();
        $this->syncCurrentYearDepreciationInputs();
    }

    #[On('fixed-asset-updated')]
    public function refreshAfterAssetUpdated(): void
    {
        $this->editing_asset_id = null;
        $this->editing_posted_ratio_asset_id = null;
        unset($this->fixedAssets);
        $this->syncActiveCategory();
        $this->syncCurrentYearDepreciationInputs();
    }

    protected function syncActiveCategory(): void
    {
        $categories = $this->assetCategories();

        if ($categories === []) {
            $this->active_category = self::CATEGORY_ALL;

            return;
        }

        if (count($categories) === 1) {
            $this->active_category = $categories[0];

            return;
        }

        if ($this->active_category !== self::CATEGORY_ALL && ! in_array($this->active_category, $categories, true)) {
            $this->active_category = self::CATEGORY_ALL;
        }
    }

    public function startEditAsset(int $assetId): void
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $asset = $unit->fixedAssets()->whereKey($assetId)->first();

        if ($asset === null || ! $this->assetIsEditable($asset)) {
            return;
        }

        $this->editing_asset_id = $assetId;
    }

    public function cancelEditAsset(): void
    {
        $this->editing_asset_id = null;
    }

    public function editingAsset(): ?FixedAsset
    {
        if ($this->editing_asset_id === null) {
            return null;
        }

        $unit = auth()->user()->selectedBusinessUnitOrFail();

        return $unit->fixedAssets()->whereKey($this->editing_asset_id)->first();
    }

    public function assetIsEditable(FixedAsset $asset): bool
    {
        return $asset->hasNoActiveDepreciationTransactions() && ! $asset->hasManualAdjustments();
    }

    public function render()
    {
        return view('livewire.pages.fixed-assets-index');
    }

    public function startOpeningTransferConfirm(int $assetId): void
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $asset = $unit->fixedAssets()->whereKey($assetId)->first();

        if ($asset === null || ! $asset->needsInitialOpeningTransfer($this->fiscalYear())) {
            return;
        }

        $this->opening_transfer_asset_id = $assetId;
    }

    public function cancelOpeningTransferConfirm(): void
    {
        $this->opening_transfer_asset_id = null;
    }

    public function submitOpeningTransfer(): void
    {
        if ($this->opening_transfer_asset_id === null) {
            return;
        }

        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $asset = $unit->fixedAssets()->whereKey($this->opening_transfer_asset_id)->first();
        $fiscalYear = $this->fiscalYear();

        if ($asset === null) {
            $this->opening_transfer_asset_id = null;

            return;
        }

        try {
            app(DepreciationService::class)->registerInitialOpeningTransfer(
                $asset,
                $fiscalYear,
                auth()->user(),
            );
        } catch (\Throwable $e) {
            session()->flash('fixed_asset_panel_error', __('fixed_assets.messages.opening_transfer_failed').': '.$e->getMessage());
            $this->opening_transfer_asset_id = null;

            return;
        }

        session()->flash('fixed_asset_panel_message', __('fixed_assets.messages.opening_transfer_registered'));
        $this->opening_transfer_asset_id = null;
        unset($this->fixedAssets);
        $this->syncCurrentYearDepreciationInputs();
        $this->dispatch('dashboard-transaction-created');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function openingTransferConfirmSummary(): ?array
    {
        if ($this->opening_transfer_asset_id === null) {
            return null;
        }

        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $asset = $unit->fixedAssets()->with('account')->whereKey($this->opening_transfer_asset_id)->first();

        if ($asset === null) {
            return null;
        }

        $fiscalYear = $this->fiscalYear();
        $openingBalance = app(DepreciationService::class)->calculateOpeningBalanceFor($asset, $fiscalYear);

        return [
            'asset_id' => $asset->id,
            'asset_name' => $asset->name,
            'acquisition_date' => $asset->acquisition_date?->toDateString(),
            'first_registration_date' => $asset->first_registration_date?->toDateString(),
            'asset_category' => $asset->asset_category,
            'opening_balance' => $openingBalance,
        ];
    }

    public function assetNeedsOpeningTransfer(FixedAsset $asset): bool
    {
        return $asset->needsInitialOpeningTransfer($this->fiscalYear());
    }

    public function toggleAssetSchedule(int $assetId): void
    {
        if (in_array($assetId, $this->expanded_asset_ids, true)) {
            $this->expanded_asset_ids = array_values(array_filter(
                $this->expanded_asset_ids,
                fn (int $id): bool => $id !== $assetId,
            ));

            return;
        }

        $this->expanded_asset_ids[] = $assetId;
    }

    public function currentYearDepreciationAmount(FixedAsset $asset): ?int
    {
        $entry = $this->currentYearDepreciationEntry($asset);

        return $entry !== null ? (int) $entry->total_amount : null;
    }

    public function currentYearDepreciationDeductiblePreview(FixedAsset $asset): ?int
    {
        $entry = $this->currentYearDepreciationEntry($asset);

        if ($entry === null) {
            return null;
        }

        $rawPercent = $this->businessUsagePercents[$asset->id] ?? null;

        if ($rawPercent === null || $rawPercent === '' || ! is_numeric($rawPercent)) {
            return null;
        }

        $percent = (float) $rawPercent;

        if ($percent < 0 || $percent > 100) {
            return null;
        }

        return (int) floor((int) $entry->total_amount * ($percent / 100));
    }

    public function japaneseAmountLabel(?int $amount): string
    {
        return $this->formatJapaneseAmount($amount);
    }

    public function postCurrentYearDepreciation(int $assetId): void
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $asset = $unit->fixedAssets()->with(['depreciationEntries' => fn ($query) => $query->where('fiscal_year_id', $this->fiscalYear()->id)])->whereKey($assetId)->first();

        if ($asset === null) {
            return;
        }

        $entry = $this->currentYearDepreciationEntry($asset);

        if ($entry === null || ! $entry->isUnposted()) {
            return;
        }

        $rawPercent = $this->businessUsagePercents[$assetId] ?? null;

        if ($rawPercent === null || $rawPercent === '' || ! is_numeric($rawPercent)) {
            session()->flash('fixed_asset_panel_error', __('fixed_assets.list.depreciation.invalid_percent'));

            return;
        }

        $percent = (float) $rawPercent;

        if ($percent < 0 || $percent > 100) {
            session()->flash('fixed_asset_panel_error', __('fixed_assets.list.depreciation.invalid_percent'));

            return;
        }

        try {
            app(DepreciationService::class)->postWithRatio($entry, $percent / 100, auth()->user());
        } catch (\Throwable $e) {
            session()->flash('fixed_asset_panel_error', $e->getMessage());

            return;
        }

        session()->flash('fixed_asset_panel_message', __('fixed_assets.list.depreciation.success', [
            'name' => $asset->name,
        ]));
        unset($this->fixedAssets);
        $this->syncCurrentYearDepreciationInputs();
        $this->dispatch('dashboard-transaction-created');
    }

    public function startEditPostedCurrentYearDepreciation(int $assetId): void
    {
        $entry = $this->findPostedCurrentYearEntryForAsset($assetId);

        if ($entry === null) {
            return;
        }

        $this->editing_posted_ratio_asset_id = $assetId;
        $this->businessUsagePercents[$assetId] = (int) round((float) $entry->business_usage_ratio * 100);
        $this->resetErrorBag();
    }

    public function cancelEditPostedCurrentYearDepreciation(): void
    {
        if ($this->editing_posted_ratio_asset_id !== null) {
            $this->syncBusinessUsagePercentForAsset($this->editing_posted_ratio_asset_id);
        }

        $this->editing_posted_ratio_asset_id = null;
        $this->resetErrorBag();
    }

    public function submitEditPostedCurrentYearDepreciation(int $assetId): void
    {
        if ($this->editing_posted_ratio_asset_id !== $assetId) {
            return;
        }

        $entry = $this->findPostedCurrentYearEntryForAsset($assetId);

        if ($entry === null) {
            $this->cancelEditPostedCurrentYearDepreciation();

            return;
        }

        $this->validate([
            "businessUsagePercents.$assetId" => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        try {
            app(DepreciationService::class)->updateBusinessUsageRatio(
                $entry,
                ((int) $this->businessUsagePercents[$assetId]) / 100,
                auth()->user(),
            );
        } catch (\Throwable $e) {
            session()->flash('fixed_asset_panel_error', __('fixed_assets.messages.adjust_failed').': '.$e->getMessage());

            return;
        }

        session()->flash('fixed_asset_panel_message', __('fixed_assets.messages.adjusted'));
        $this->editing_posted_ratio_asset_id = null;
        unset($this->fixedAssets);
        $this->syncCurrentYearDepreciationInputs();
        $this->dispatch('dashboard-transaction-created');
    }

    public function assetTaxTypeLabel(FixedAsset $asset): string
    {
        $debitEntry = $this->assetAcquisitionTransaction($asset)
            ?->journalEntries
            ->firstWhere('type', JournalEntry::TYPE_DEBIT);

        $taxType = $debitEntry?->tax_type;

        if (! is_string($taxType) || $taxType === '') {
            $taxType = $this->inferAssetTaxType($asset);
        }

        return $taxType === null ? '-' : $this->taxTypeLabel($taxType);
    }

    private function inferAssetTaxType(FixedAsset $asset): ?string
    {
        if ((int) $asset->tax_amount === 0) {
            return JournalEntry::TAX_TYPE_OUT_OF_SCOPE;
        }

        $grossAmount = (int) $asset->acquisition_cost;

        foreach ([JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8] as $taxType) {
            $normalized = $this->fixedAssetAmountsFromGross($grossAmount, $taxType);

            if ($normalized['tax_amount'] === (int) $asset->tax_amount) {
                return $taxType;
            }
        }

        return JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;
    }

    private function taxTypeLabel(string $taxType): string
    {
        return match ($taxType) {
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10 => '10%',
            JournalEntry::TAX_TYPE_EXEMPT => __('transactions.journal_form.tax_type_labels.'.JournalEntry::TAX_TYPE_EXEMPT),
            JournalEntry::TAX_TYPE_OUT_OF_SCOPE => __('transactions.journal_form.tax_type_labels.'.JournalEntry::TAX_TYPE_OUT_OF_SCOPE),
            default => __('transactions.journal_form.tax_type_labels.'.$taxType),
        };
    }

    /**
     * @return array{taxable_amount: int, tax_amount: int}
     */
    private function fixedAssetAmountsFromGross(int $grossAmount, string $taxType): array
    {
        $rate = match ($taxType) {
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10 => 10,
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8 => 8,
            JournalEntry::TAX_TYPE_EXEMPT,
            JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            JournalEntry::TAX_TYPE_ZERO_RATED => 0,
            default => 0,
        };

        if ($rate === 0) {
            return [
                'taxable_amount' => $grossAmount,
                'tax_amount' => 0,
            ];
        }

        $taxableAmount = intdiv($grossAmount * 100, 100 + $rate);

        return [
            'taxable_amount' => $taxableAmount,
            'tax_amount' => $grossAmount - $taxableAmount,
        ];
    }

    public function assetPaymentSourceName(FixedAsset $asset): string
    {
        $creditEntry = $this->assetAcquisitionTransaction($asset)
            ?->journalEntries
            ->firstWhere('type', JournalEntry::TYPE_CREDIT);

        return $creditEntry?->subAccount?->name ?? '-';
    }

    public function assetAcquisitionDescription(FixedAsset $asset): string
    {
        return $this->assetAcquisitionTransaction($asset)?->description ?? '-';
    }

    private function assetAcquisitionTransaction(FixedAsset $asset): ?Transaction
    {
        $transaction = $asset->activeAcquisitionTransaction();

        if ($transaction === null) {
            return null;
        }

        $transaction->loadMissing('journalEntries.subAccount.account');

        return $transaction;
    }

    public function currentYearDepreciationEntry(FixedAsset $asset): ?DepreciationEntry
    {
        if ($asset->relationLoaded('depreciationEntries')) {
            /** @var ?DepreciationEntry $entry */
            $entry = $asset->depreciationEntries->first();

            return $entry;
        }

        return $asset->depreciationEntries()
            ->where('fiscal_year_id', $this->fiscalYear()->id)
            ->first();
    }

    private function syncCurrentYearDepreciationInputs(): void
    {
        foreach ($this->fixedAssets as $asset) {
            $this->syncBusinessUsagePercentForAsset($asset->id, $asset);
        }
    }

    private function syncBusinessUsagePercentForAsset(int $assetId, ?FixedAsset $asset = null): void
    {
        $asset ??= $this->fixedAssets->firstWhere('id', $assetId);

        if (! $asset instanceof FixedAsset) {
            return;
        }

        $entry = $this->currentYearDepreciationEntry($asset);

        if ($entry === null) {
            return;
        }

        $this->businessUsagePercents[$asset->id] = (int) round((float) $entry->business_usage_ratio * 100);
    }

    /**
     * @return list<array{
     *     year: int,
     *     months: int,
     *     calc_amount: int|null,
     *     calc_ending: int|null,
     *     actual_amount: int|null,
     *     actual_ordinary_amount: int|null,
     *     actual_special_amount: int|null,
     *     actual_business_usage_percent: int|null,
     *     actual_deductible_amount: int|null,
     *     actual_ending: int|null,
     *     entry_id: int|null,
     *     is_editable: bool,
     *     is_manually_adjusted: bool,
     *     is_posted: bool,
     *     is_current: bool,
     * }>
     */
    public function assetSchedule(FixedAsset $asset): array
    {
        $service = app(DepreciationService::class);
        $actual = $service->calculateDepreciationScheduleUntilFullyDepreciated($asset);
        $calc = $service->calculateDepreciationScheduleUntilFullyDepreciated($asset, ignoreFactual: true);

        $years = array_values(array_unique([...array_keys($actual), ...array_keys($calc)]));
        sort($years);

        $currentYear = $this->fiscalYear()->year;

        $entriesByYear = $asset->depreciationEntries()
            ->with('fiscalYear:id,year,is_closed')
            ->get()
            ->keyBy(fn ($entry): int => (int) $entry->fiscalYear->year);

        return array_map(function (int $year) use ($actual, $calc, $currentYear, $entriesByYear): array {
            $entry = $entriesByYear->get($year);

            $isEditable = $entry !== null
                && $entry->isUnposted()
                && $entry->fiscalYear !== null
                && ! $entry->fiscalYear->is_closed;

            return [
                'year' => $year,
                'months' => (int) ($actual[$year]['months'] ?? $calc[$year]['months'] ?? 0),
                'calc_amount' => isset($calc[$year]) ? (int) $calc[$year]['total_amount'] : null,
                'calc_ending' => isset($calc[$year]) ? (int) $calc[$year]['ending_balance'] : null,
                'actual_amount' => isset($actual[$year]) ? (int) $actual[$year]['total_amount'] : null,
                'actual_opening_balance' => isset($actual[$year]) ? (int) $actual[$year]['opening_balance'] : null,
                'actual_ordinary_amount' => $entry !== null ? (int) $entry->ordinary_amount : null,
                'actual_special_amount' => $entry !== null ? (int) $entry->special_amount : null,
                'actual_business_usage_percent' => $entry !== null
                    ? (int) round((float) $entry->business_usage_ratio * 100)
                    : null,
                'actual_deductible_amount' => $entry !== null ? (int) $entry->deductible_amount : null,
                'actual_ending' => isset($actual[$year]) ? (int) $actual[$year]['ending_balance'] : null,
                'entry_id' => $entry?->id,
                'is_editable' => $isEditable,
                'is_manually_adjusted' => $entry !== null && (bool) $entry->is_manually_adjusted,
                'is_posted' => $entry !== null && ! $entry->isUnposted(),
                'has_opening_balance_override' => $entry !== null && $entry->opening_balance_override !== null,
                'is_current' => $year === $currentYear,
            ];
        }, $years);
    }

    public function startEditEntry(int $entryId): void
    {
        $entry = $this->findEditableEntry($entryId);

        if ($entry === null) {
            return;
        }

        $service = app(DepreciationService::class);
        $schedule = $service->calculateDepreciationScheduleUntilFullyDepreciated($entry->fixedAsset);
        $year = (int) $entry->fiscalYear->year;

        $this->editing_entry_id = $entryId;
        $this->edit_opening_balance = (int) ($schedule[$year]['opening_balance']
            ?? $entry->opening_balance_override
            ?? 0);
        $this->edit_ordinary_amount = (int) $entry->ordinary_amount;
        $this->edit_special_amount = (int) $entry->special_amount;
        $this->edit_business_usage_percent = (int) round((float) $entry->business_usage_ratio * 100);
        $this->resetErrorBag();
    }

    public function cancelEditEntry(): void
    {
        $this->editing_entry_id = null;
        $this->edit_opening_balance = null;
        $this->edit_ordinary_amount = null;
        $this->edit_special_amount = null;
        $this->edit_business_usage_percent = null;
        $this->resetErrorBag();
    }

    public function submitEditEntry(): void
    {
        if ($this->editing_entry_id === null) {
            return;
        }

        $entry = $this->findEditableEntry($this->editing_entry_id);

        if ($entry === null) {
            $this->cancelEditEntry();

            return;
        }

        $this->validate([
            'edit_opening_balance' => ['required', 'integer', 'min:0'],
            'edit_ordinary_amount' => ['required', 'integer', 'min:0'],
            'edit_special_amount' => ['required', 'integer', 'min:0'],
            'edit_business_usage_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        try {
            app(DepreciationService::class)->adjustEntry($entry, [
                'opening_balance' => (int) $this->edit_opening_balance,
                'ordinary_amount' => (int) $this->edit_ordinary_amount,
                'special_amount' => (int) $this->edit_special_amount,
                'business_usage_ratio' => ((int) $this->edit_business_usage_percent) / 100,
            ], auth()->user());
        } catch (\Throwable $e) {
            session()->flash('fixed_asset_panel_error', __('fixed_assets.messages.adjust_failed').': '.$e->getMessage());

            return;
        }

        session()->flash('fixed_asset_panel_message', __('fixed_assets.messages.adjusted'));
        $this->cancelEditEntry();
        unset($this->fixedAssets);
        $this->dispatch('dashboard-transaction-created');
    }

    private function findEditableEntry(int $entryId): ?DepreciationEntry
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();

        $entry = DepreciationEntry::query()
            ->with(['fiscalYear', 'fixedAsset'])
            ->whereHas('fixedAsset', fn ($q) => $q->where('business_unit_id', $unit->id))
            ->whereKey($entryId)
            ->first();

        if ($entry === null || ! $entry->isUnposted() || $entry->fiscalYear === null || $entry->fiscalYear->is_closed) {
            return null;
        }

        return $entry;
    }

    private function findPostedCurrentYearEntryForAsset(int $assetId): ?DepreciationEntry
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();

        $entry = DepreciationEntry::query()
            ->with(['fiscalYear', 'fixedAsset', 'transaction'])
            ->where('fiscal_year_id', $this->fiscalYear()->id)
            ->where('fixed_asset_id', $assetId)
            ->whereHas('fixedAsset', fn ($query) => $query->where('business_unit_id', $unit->id))
            ->first();

        if ($entry === null || $entry->isUnposted() || $entry->fiscalYear === null || $entry->fiscalYear->is_closed) {
            return null;
        }

        return $entry;
    }

    private function fiscalYear(): FiscalYear
    {
        return auth()->user()->selectedBusinessUnitOrFail()->currentFiscalYear;
    }
}
