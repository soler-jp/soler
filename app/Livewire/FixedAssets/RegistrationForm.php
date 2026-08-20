<?php

namespace App\Livewire\FixedAssets;

use App\Models\Account;
use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\SubAccount;
use App\Services\DepreciationService;
use App\Support\PaymentSource\PaymentAccountGroup;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

class RegistrationForm extends Component
{
    public const CATEGORY_ADVANCED = 'advanced';

    private const CAR_CATEGORIES = [
        FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR,
        FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR,
        FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
        FixedAsset::ASSET_CATEGORY_USED_LIGHT_CAR,
    ];

    private const USED_CAR_CATEGORIES = [
        FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
        FixedAsset::ASSET_CATEGORY_USED_LIGHT_CAR,
    ];

    private const DEPRECIABLE_ASSET_ACCOUNT_NAMES = [
        '建物',
        '建物附属設備',
        '機械装置',
        '車両運搬具',
        '工具器具備品',
    ];

    private const FIXED_ASSET_TAX_TYPES = [
        JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        JournalEntry::TAX_TYPE_EXEMPT,
        JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
    ];

    public string $selected_category = FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR;

    public bool $confirming = false;

    public string $car_name = '';

    public string $car_acquisition_date = '';

    public string $car_first_registration_date = '';

    public $car_gross_amount = null;

    public string $car_tax_type = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;

    public ?int $car_payment_sub_account_id = null;

    public string $car_transaction_description = '';

    public ?int $adv_asset_sub_account_id = null;

    public ?int $adv_payment_sub_account_id = null;

    public string $adv_name = '';

    public string $adv_acquisition_date = '';

    public $adv_gross_amount = null;

    public string $adv_tax_type = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;

    public $adv_useful_life = null;

    public string $adv_transaction_description = '';

    public ?FixedAsset $asset = null;

    public function mount(?FixedAsset $asset = null): void
    {
        $fiscalYear = $this->fiscalYear();
        $this->car_acquisition_date = $fiscalYear->start_date->toDateString();
        $this->adv_acquisition_date = $fiscalYear->start_date->toDateString();
        $this->car_tax_type = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;
        $this->adv_tax_type = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;

        if ($asset !== null) {
            $this->asset = $asset;
            $this->prefillFromAsset($asset);
        }
    }

    public function isEditMode(): bool
    {
        return $this->asset !== null;
    }

    private function prefillFromAsset(FixedAsset $asset): void
    {
        $isCar = in_array($asset->asset_category, self::CAR_CATEGORIES, true);

        $activeAcquisition = $asset->activeAcquisitionTransaction();
        $creditEntry = $activeAcquisition?->journalEntries->firstWhere('type', 'credit');
        $paymentSubAccountId = $creditEntry?->sub_account_id;
        $description = $activeAcquisition?->description;

        if ($isCar) {
            $this->selected_category = $asset->asset_category;
            $this->car_name = $asset->name;
            $this->car_acquisition_date = $asset->acquisition_date?->toDateString() ?? '';
            $this->car_first_registration_date = $asset->first_registration_date?->toDateString() ?? '';
            $this->car_gross_amount = (int) $asset->acquisition_cost;
            $this->car_tax_type = $this->inferTaxTypeFromAsset($asset);
            $this->car_payment_sub_account_id = $paymentSubAccountId !== null ? (int) $paymentSubAccountId : null;
            $this->car_transaction_description = $description ?? '';

            return;
        }

        $this->selected_category = self::CATEGORY_ADVANCED;
        $this->adv_name = $asset->name;
        $this->adv_acquisition_date = $asset->acquisition_date?->toDateString() ?? '';
        $this->adv_gross_amount = (int) $asset->acquisition_cost;
        $this->adv_tax_type = $this->inferTaxTypeFromAsset($asset);
        $this->adv_useful_life = (int) $asset->useful_life;
        $this->adv_payment_sub_account_id = $paymentSubAccountId !== null ? (int) $paymentSubAccountId : null;
        $this->adv_transaction_description = $description ?? '';
    }

    public function hasActiveAcquisitionTransaction(): bool
    {
        return $this->asset !== null && $this->asset->activeAcquisitionTransaction() !== null;
    }

    public function setCategory(string $category): void
    {
        if ($this->isEditMode()) {
            return;
        }

        if (! in_array($category, $this->allSelectableCategories(), true)) {
            return;
        }

        $this->selected_category = $category;
        $this->confirming = false;
    }

    public function cancelConfirm(): void
    {
        $this->confirming = false;
    }

    public function isCarPresetSelected(): bool
    {
        return in_array($this->selected_category, self::CAR_CATEGORIES, true);
    }

    public function isAdvancedSelected(): bool
    {
        return $this->selected_category === self::CATEGORY_ADVANCED;
    }

    public function isUsedCarSelected(): bool
    {
        return in_array($this->selected_category, self::USED_CAR_CATEGORIES, true);
    }

    /**
     * @return list<string>
     */
    public function selectableCategories(): array
    {
        return self::CAR_CATEGORIES;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function fixedAssetTaxTypeOptions(): array
    {
        return collect(self::FIXED_ASSET_TAX_TYPES)
            ->mapWithKeys(fn (string $taxType): array => [
                $taxType => $this->taxTypeLabel($taxType),
            ])
            ->all();
    }

    /**
     * @return Collection<int, PaymentAccountGroup>
     */
    #[Computed]
    public function paymentAccounts(): Collection
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();

        return $unit->paymentSourceGroups(BusinessUnit::PAYMENT_ACCOUNT_PRESET_PAYMENT);
    }

    /**
     * @return Collection<int, Account>
     */
    #[Computed]
    public function assetAccounts(): Collection
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();

        return $unit->accounts()
            ->with(['subAccounts' => fn ($q) => $q->where('visibility', '!=', SubAccount::VISIBILITY_HIDDEN)])
            ->whereIn('name', self::DEPRECIABLE_ASSET_ACCOUNT_NAMES)
            ->get();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function carPresetSummary(): ?array
    {
        if (! $this->isCarPresetSelected()) {
            return null;
        }

        if ($this->paymentRequired() && $this->car_payment_sub_account_id === null) {
            return null;
        }

        $fiscalYear = $this->fiscalYear();
        $gross = (int) ($this->car_gross_amount ?? 0);
        $taxType = $this->car_tax_type;
        ['taxable_amount' => $taxableAmount, 'tax_amount' => $tax] = $this->fixedAssetAmountsFromGross(
            $gross,
            $taxType,
        );
        $paymentSub = $this->car_payment_sub_account_id !== null
            ? SubAccount::with('account')->find($this->car_payment_sub_account_id)
            : null;

        return [
            'category' => $this->selected_category,
            'name' => $this->car_name,
            'acquisition_date' => $this->car_acquisition_date,
            'first_registration_date' => $this->car_first_registration_date !== '' ? $this->car_first_registration_date : null,
            'gross_amount' => $gross,
            'tax_type' => $taxType,
            'tax_type_label' => $this->taxTypeLabel($taxType),
            'tax_amount' => $tax,
            'taxable_amount' => $taxableAmount,
            'payment_label' => $paymentSub?->displayName(),
            'description' => $this->resolveDescription($this->car_transaction_description, $this->car_name),
            'is_past_acquisition' => $this->isPastAcquisition($this->car_acquisition_date, $fiscalYear),
        ];
    }

    /**
     * 取得仕訳の再作成 or 新規作成のために payment picker が必要か判定する。
     * 新規モードなら常に必要。編集モードなら active な取得仕訳があるときのみ必要。
     */
    public function paymentRequired(): bool
    {
        if (! $this->isEditMode()) {
            return true;
        }

        return $this->hasActiveAcquisitionTransaction();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function advancedSummary(): ?array
    {
        if (! $this->isAdvancedSelected()) {
            return null;
        }

        if (! $this->isEditMode() && (
            $this->adv_asset_sub_account_id === null
            || $this->adv_payment_sub_account_id === null
        )) {
            return null;
        }

        if ($this->paymentRequired() && $this->adv_payment_sub_account_id === null) {
            return null;
        }

        $fiscalYear = $this->fiscalYear();
        $gross = (int) ($this->adv_gross_amount ?? 0);
        $taxType = $this->adv_tax_type;
        ['taxable_amount' => $taxableAmount, 'tax_amount' => $tax] = $this->fixedAssetAmountsFromGross(
            $gross,
            $taxType,
        );
        $assetSub = $this->adv_asset_sub_account_id !== null
            ? SubAccount::with('account')->find($this->adv_asset_sub_account_id)
            : null;
        $paymentSub = $this->adv_payment_sub_account_id !== null
            ? SubAccount::with('account')->find($this->adv_payment_sub_account_id)
            : null;
        $assetAccountLabel = $this->isEditMode()
            ? ($this->asset?->account?->name ?? $this->asset?->asset_category ?? '')
            : ($assetSub?->account?->name
                .($assetSub && $assetSub->name !== $assetSub->account?->name ? ' / '.$assetSub->name : ''));

        return [
            'name' => $this->adv_name,
            'acquisition_date' => $this->adv_acquisition_date,
            'gross_amount' => $gross,
            'tax_type' => $taxType,
            'tax_type_label' => $this->taxTypeLabel($taxType),
            'tax_amount' => $tax,
            'taxable_amount' => $taxableAmount,
            'useful_life' => (int) ($this->adv_useful_life ?? 0),
            'asset_account_label' => $assetAccountLabel,
            'payment_label' => $paymentSub?->displayName(),
            'description' => $this->resolveDescription($this->adv_transaction_description, $this->adv_name),
            'is_past_acquisition' => $this->isPastAcquisition($this->adv_acquisition_date, $fiscalYear),
        ];
    }

    public function confirmCarPreset(): void
    {
        if (! $this->isCarPresetSelected()) {
            return;
        }

        $this->validate($this->carPresetValidationRules());
        $this->confirming = true;
    }

    public function confirmAdvanced(): void
    {
        if (! $this->isAdvancedSelected()) {
            return;
        }

        $this->validate($this->advancedValidationRules());
        $this->confirming = true;
    }

    public function submitCarPreset(): void
    {
        if (! $this->isCarPresetSelected() || ! $this->confirming) {
            return;
        }

        $user = auth()->user();
        $unit = $user->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;

        $this->validate($this->carPresetValidationRules());

        $grossAmount = (int) $this->car_gross_amount;

        $fixedAssetData = [
            'name' => $this->car_name,
            'acquisition_date' => $this->car_acquisition_date,
            'first_registration_date' => $this->car_first_registration_date !== ''
                ? $this->car_first_registration_date
                : null,
            'gross_amount' => $grossAmount,
            'tax_type' => $this->car_tax_type,
        ];

        $service = app(DepreciationService::class);

        if ($this->isEditMode()) {
            $paymentSubAccount = $this->car_payment_sub_account_id !== null
                ? SubAccount::find($this->car_payment_sub_account_id)
                : null;
            $transactionData = [
                'date' => $this->car_acquisition_date,
                'description' => $this->resolveDescription($this->car_transaction_description, $this->car_name),
            ];

            try {
                match ($this->selected_category) {
                    FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR => $service->updateNewStandardCar($this->asset, $fixedAssetData, $paymentSubAccount, $transactionData, $user),
                    FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR => $service->updateNewLightCar($this->asset, $fixedAssetData, $paymentSubAccount, $transactionData, $user),
                    FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR => $service->updateUsedStandardCar($this->asset, $fixedAssetData, $paymentSubAccount, $transactionData, $user),
                    FixedAsset::ASSET_CATEGORY_USED_LIGHT_CAR => $service->updateUsedLightCar($this->asset, $fixedAssetData, $paymentSubAccount, $transactionData, $user),
                };
            } catch (\Throwable $e) {
                session()->flash('fixed_asset_registration_error', __('fixed_assets.messages.update_failed').': '.$e->getMessage());
                $this->confirming = false;

                return;
            }

            $this->asset->refresh();
            $this->prefillFromAsset($this->asset);
            session()->flash('fixed_asset_registration_message', __('fixed_assets.messages.updated'));
            $this->confirming = false;
            $this->dispatch('fixed-asset-updated');
            $this->dispatch('dashboard-transaction-created');

            return;
        }

        $paymentSubAccount = SubAccount::findOrFail($this->car_payment_sub_account_id);

        $transactionData = [
            'date' => $this->car_acquisition_date,
            'description' => $this->resolveDescription($this->car_transaction_description, $this->car_name),
        ];

        $allowPast = $this->isPastAcquisition($this->car_acquisition_date, $fiscalYear);

        try {
            match ($this->selected_category) {
                FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR => $service->registerNewStandardCar($fiscalYear, $paymentSubAccount, $fixedAssetData, $transactionData, $allowPast, $user),
                FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR => $service->registerNewLightCar($fiscalYear, $paymentSubAccount, $fixedAssetData, $transactionData, $allowPast, $user),
                FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR => $service->registerUsedStandardCar($fiscalYear, $paymentSubAccount, $fixedAssetData, $transactionData, $allowPast, $user),
                FixedAsset::ASSET_CATEGORY_USED_LIGHT_CAR => $service->registerUsedLightCar($fiscalYear, $paymentSubAccount, $fixedAssetData, $transactionData, $allowPast, $user),
            };
        } catch (\Throwable $e) {
            session()->flash('fixed_asset_registration_error', __('fixed_assets.messages.registration_failed').': '.$e->getMessage());
            $this->confirming = false;

            return;
        }

        session()->flash('fixed_asset_registration_message', __('fixed_assets.messages.registered'));
        $this->resetCarForm($fiscalYear->start_date->toDateString());
        $this->confirming = false;
        $this->dispatch('fixed-asset-created');
        $this->dispatch('dashboard-transaction-created');
    }

    public function submitAdvanced(): void
    {
        if (! $this->isAdvancedSelected() || ! $this->confirming) {
            return;
        }

        $user = auth()->user();
        $unit = $user->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;

        $this->validate($this->advancedValidationRules());

        $grossAmount = (int) $this->adv_gross_amount;

        if ($this->isEditMode()) {
            $fixedAssetData = [
                'name' => $this->adv_name,
                'acquisition_date' => $this->adv_acquisition_date,
                'first_registration_date' => null,
                'gross_amount' => $grossAmount,
                'tax_type' => $this->adv_tax_type,
                'useful_life' => (int) $this->adv_useful_life,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
            ];

            $paymentSubAccount = $this->adv_payment_sub_account_id !== null
                ? SubAccount::find($this->adv_payment_sub_account_id)
                : null;
            $transactionData = [
                'date' => $this->adv_acquisition_date,
                'description' => $this->resolveDescription($this->adv_transaction_description, $this->adv_name),
            ];

            try {
                app(DepreciationService::class)->updateFixedAsset($this->asset, $fixedAssetData, $paymentSubAccount, $transactionData, $user);
            } catch (\Throwable $e) {
                session()->flash('fixed_asset_registration_error', __('fixed_assets.messages.update_failed').': '.$e->getMessage());
                $this->confirming = false;

                return;
            }

            $this->asset->refresh();
            $this->prefillFromAsset($this->asset);
            session()->flash('fixed_asset_registration_message', __('fixed_assets.messages.updated'));
            $this->confirming = false;
            $this->dispatch('fixed-asset-updated');
            $this->dispatch('dashboard-transaction-created');

            return;
        }

        $assetSubAccount = SubAccount::with('account')->findOrFail($this->adv_asset_sub_account_id);
        $paymentSubAccount = SubAccount::findOrFail($this->adv_payment_sub_account_id);

        $fixedAssetData = [
            'name' => $this->adv_name,
            'asset_category' => $assetSubAccount->account->name,
            'acquisition_date' => $this->adv_acquisition_date,
            'first_registration_date' => null,
            'gross_amount' => $grossAmount,
            'tax_type' => $this->adv_tax_type,
            'useful_life' => (int) $this->adv_useful_life,
            'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
        ];

        $transactionData = [
            'date' => $this->adv_acquisition_date,
            'description' => $this->resolveDescription($this->adv_transaction_description, $this->adv_name),
        ];

        $allowPast = $this->isPastAcquisition($this->adv_acquisition_date, $fiscalYear);

        try {
            app(DepreciationService::class)->registerFixedAsset(
                $fiscalYear,
                $assetSubAccount,
                $paymentSubAccount,
                $fixedAssetData,
                $transactionData,
                $allowPast,
                $user,
            );
        } catch (\Throwable $e) {
            session()->flash('fixed_asset_registration_error', __('fixed_assets.messages.registration_failed').': '.$e->getMessage());
            $this->confirming = false;

            return;
        }

        session()->flash('fixed_asset_registration_message', __('fixed_assets.messages.registered'));
        $this->resetAdvancedForm($fiscalYear->start_date->toDateString());
        $this->confirming = false;
        $this->dispatch('fixed-asset-created');
        $this->dispatch('dashboard-transaction-created');
    }

    public function render()
    {
        return view('livewire.fixed-assets.registration-form');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function carPresetValidationRules(): array
    {
        $paymentRule = $this->paymentRequired()
            ? ['required', 'integer', Rule::in($this->allowedPaymentSubAccountIds())]
            : ['nullable'];

        return [
            'car_name' => ['required', 'string', 'max:255'],
            'car_acquisition_date' => ['required', 'date'],
            'car_first_registration_date' => [$this->isUsedCarSelected() ? 'required' : 'nullable', 'date'],
            'car_gross_amount' => ['required', 'integer', 'min:1'],
            'car_tax_type' => ['required', Rule::in(self::FIXED_ASSET_TAX_TYPES)],
            'car_payment_sub_account_id' => $paymentRule,
            'car_transaction_description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function advancedValidationRules(): array
    {
        $accountRule = $this->isEditMode()
            ? ['nullable']
            : ['required', 'integer', Rule::in($this->allowedAssetSubAccountIds())];
        $paymentRule = $this->paymentRequired()
            ? ['required', 'integer', Rule::in($this->allowedPaymentSubAccountIds())]
            : ['nullable'];

        return [
            'adv_asset_sub_account_id' => $accountRule,
            'adv_payment_sub_account_id' => $paymentRule,
            'adv_name' => ['required', 'string', 'max:255'],
            'adv_acquisition_date' => ['required', 'date'],
            'adv_gross_amount' => ['required', 'integer', 'min:1'],
            'adv_tax_type' => ['required', Rule::in(self::FIXED_ASSET_TAX_TYPES)],
            'adv_useful_life' => ['required', 'integer', 'min:1'],
            'adv_transaction_description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return list<int>
     */
    private function allowedPaymentSubAccountIds(): array
    {
        return $this->paymentAccounts
            ->flatMap(fn (PaymentAccountGroup $group) => $group->subAccounts->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    private function allowedAssetSubAccountIds(): array
    {
        return $this->assetAccounts
            ->flatMap(fn (Account $account) => $account->subAccounts->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    private function resolveDescription(string $entered, string $name): string
    {
        if ($entered !== '') {
            return $entered;
        }

        return __('fixed_assets.auto_description', ['name' => $name]);
    }

    private function isPastAcquisition(string $acquisitionDate, FiscalYear $fiscalYear): bool
    {
        return Carbon::parse($acquisitionDate)->lt(Carbon::parse($fiscalYear->start_date));
    }

    /**
     * @return list<string>
     */
    private function allSelectableCategories(): array
    {
        return [...self::CAR_CATEGORIES, self::CATEGORY_ADVANCED];
    }

    private function fiscalYear(): FiscalYear
    {
        return auth()->user()->selectedBusinessUnitOrFail()->currentFiscalYear;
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

    private function taxTypeLabel(string $taxType): string
    {
        return match ($taxType) {
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10 => '10%',
            JournalEntry::TAX_TYPE_EXEMPT => __('transactions.journal_form.tax_type_labels.'.JournalEntry::TAX_TYPE_EXEMPT),
            JournalEntry::TAX_TYPE_OUT_OF_SCOPE => __('transactions.journal_form.tax_type_labels.'.JournalEntry::TAX_TYPE_OUT_OF_SCOPE),
            default => __('transactions.journal_form.tax_type_labels.'.$taxType),
        };
    }

    private function inferTaxTypeFromAsset(FixedAsset $asset): string
    {
        $debitEntryTaxType = $asset->activeAcquisitionTransaction()
            ?->journalEntries
            ?->firstWhere('type', JournalEntry::TYPE_DEBIT)
            ?->tax_type;

        if (is_string($debitEntryTaxType) && in_array($debitEntryTaxType, self::FIXED_ASSET_TAX_TYPES, true)) {
            return $debitEntryTaxType;
        }

        $grossAmount = (int) $asset->acquisition_cost;
        $taxAmount = (int) $asset->tax_amount;

        if ($taxAmount === 0) {
            return JournalEntry::TAX_TYPE_OUT_OF_SCOPE;
        }

        foreach ([JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8] as $taxType) {
            $normalized = $this->fixedAssetAmountsFromGross($grossAmount, $taxType);

            if ($normalized['tax_amount'] === $taxAmount) {
                return $taxType;
            }
        }

        return JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;
    }

    private function resetCarForm(string $defaultDate): void
    {
        $this->car_name = '';
        $this->car_acquisition_date = $defaultDate;
        $this->car_first_registration_date = '';
        $this->car_gross_amount = null;
        $this->car_tax_type = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;
        $this->car_payment_sub_account_id = null;
        $this->car_transaction_description = '';
    }

    private function resetAdvancedForm(string $defaultDate): void
    {
        $this->adv_asset_sub_account_id = null;
        $this->adv_payment_sub_account_id = null;
        $this->adv_name = '';
        $this->adv_acquisition_date = $defaultDate;
        $this->adv_gross_amount = null;
        $this->adv_tax_type = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;
        $this->adv_useful_life = null;
        $this->adv_transaction_description = '';
    }
}
