<?php

namespace App\Livewire\Pages;

use App\Livewire\SolerUi\TransactionEntry\RevenueForm\Standard as RevenueFormStandard;
use App\Models\Account;
use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\SubAccount;
use App\Models\TransactionProposal;
use App\Services\ProposalConfirmer;
use App\Services\ProposalResolver;
use App\Services\ProposalReviewService;
use App\Support\InvoiceRegistrationStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

class ProposalReview extends Component
{
    public TransactionProposal $proposal;

    /**
     * @var array<string, mixed>
     */
    public array $transactionForm = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $journalForms = [];

    public ?string $flashMessage = null;

    public ?string $errorMessage = null;

    public string $selectedProposalCategory = 'expense';

    public string $counterpartyResolutionMode = 'existing';

    public bool $showExpandedExpenseReviewAccounts = false;

    public bool $revenueWithholding = false;

    public function mount(TransactionProposal $proposal): void
    {
        $actor = auth()->user();

        $this->proposal = app(ProposalResolver::class)->resolve($proposal, $actor);
        $this->proposal = app(ProposalReviewService::class)->ensureSimpleReviewDebitPlaceholder($this->proposal, $actor);
        $this->hydrateForms();
    }

    public function render(): View
    {
        $view = app(ProposalReviewService::class)->build($this->proposal, auth()->user());
        $subAccountMeta = $this->subAccountMeta();

        return view('livewire.pages.proposal-review', [
            'reviewView' => $view,
            'counterpartyOptions' => $this->counterpartyOptions(),
            'subAccountOptions' => $this->subAccountOptions(),
            'subAccountMeta' => $subAccountMeta,
            'taxTypeOptions' => $this->taxTypeOptions(),
            'invoiceStatusOptions' => InvoiceRegistrationStatus::VALUES,
            'sideOptions' => JournalProposal::SIDES,
            'isFinalized' => $this->proposal->status !== TransactionProposal::STATUS_UNREVIEWED,
            'isRevenueProposal' => $this->isRevenueProposal($subAccountMeta),
            'counterpartyHasInformation' => $this->counterpartyHasInformation(),
            'counterpartyRegistrationState' => $this->counterpartyRegistrationState($view),
            'counterpartyResolutionModeOptions' => $this->counterpartyResolutionModeOptions(),
            'standardProposalCategoryOptions' => $this->standardProposalCategoryOptions(),
            'paymentSourceAccounts' => $this->paymentSourceAccounts(),
            'standardSimpleTaxOptions' => $this->standardSimpleTaxOptions(),
            'expenseReviewSubAccountOptions' => $this->expenseReviewSubAccountOptions(),
            'revenueReceiptSubAccountGroups' => $this->revenueReceiptSubAccountGroups(),
            'revenueTaxOptions' => $this->revenueTaxOptions(),
            'revenueJournalContext' => $this->revenueJournalContext($subAccountMeta),
            'standardSimpleReviewContext' => $this->standardSimpleReviewContext($view, $subAccountMeta),
            'approveActionLabel' => $this->hasAnyOverrides()
                ? __('proposals.review.actions.approve_with_changes')
                : __('proposals.review.actions.approve_as_is'),
        ]);
    }

    public function updated(string $name, mixed $value): void
    {
        if (str_starts_with($name, 'journalForms.')) {
            $this->syncSimpleAmountForms($name, $value);
        }

        if (str_starts_with($name, 'transactionForm.') && str_ends_with($name, '.value')) {
            $field = str($name)->after('transactionForm.')->beforeLast('.value')->value();
            $this->syncTransactionOverrideState($field);
        }

        if (str_starts_with($name, 'journalForms.') && str_ends_with($name, '.value')) {
            $segments = explode('.', $name);

            if (count($segments) >= 4) {
                $journalProposalId = (int) $segments[1];
                $field = $segments[2];
                $this->syncJournalOverrideState($journalProposalId, $field);
            }
        }

        if ($name === 'revenueWithholding' || str_starts_with($name, 'journalForms.')) {
            $this->syncRevenueWithholdingForms($name);
        }
    }

    public function updatedSelectedProposalCategory(string $value): void
    {
        $pair = $this->standardSimpleJournalPair();

        if ($pair === null) {
            return;
        }

        [$debitJournalId] = $pair;

        $this->journalForms[$debitJournalId]['sub_account_id']['value'] = match ($value) {
            'purchase' => $this->defaultPurchaseReviewSubAccountId(),
            'expense' => $this->defaultExpenseReviewSubAccountId($debitJournalId),
            default => $this->journalForms[$debitJournalId]['sub_account_id']['value'] ?? null,
        };

        $this->syncJournalOverrideState($debitJournalId, 'sub_account_id');
    }

    public function toggleReviewExpenseExpanded(): void
    {
        $this->showExpandedExpenseReviewAccounts = ! $this->showExpandedExpenseReviewAccounts;
    }

    public function resetReviewTransactionField(string $field): void
    {
        if (! array_key_exists($field, $this->transactionForm)) {
            return;
        }

        $this->transactionForm[$field]['value'] = $this->transactionBaseValue($field);
        $this->syncTransactionOverrideState($field);
    }

    public function resetReviewJournalField(int $journalProposalId, string $field): void
    {
        if (! isset($this->journalForms[$journalProposalId][$field])) {
            return;
        }

        if ($field === 'amount') {
            $pair = $this->simpleJournalPair();

            if ($pair !== null) {
                [$debitJournalId, $creditJournalId] = $pair;
                $baseValue = $this->journalBaseValue($creditJournalId, 'amount');
                $this->journalForms[$debitJournalId]['amount']['value'] = $baseValue;
                $this->journalForms[$creditJournalId]['amount']['value'] = $baseValue;
                $this->syncJournalOverrideState($debitJournalId, 'amount');
                $this->syncJournalOverrideState($creditJournalId, 'amount');
            }

            return;
        }

        $this->journalForms[$journalProposalId][$field]['value'] = $this->journalBaseValue($journalProposalId, $field);
        $this->syncJournalOverrideState($journalProposalId, $field);
    }

    public function reviewTransactionFieldIsChanged(string $field): bool
    {
        return (bool) ($this->transactionForm[$field]['is_overridden'] ?? false);
    }

    public function reviewJournalFieldIsChanged(int $journalProposalId, string $field): bool
    {
        return (bool) ($this->journalForms[$journalProposalId][$field]['is_overridden'] ?? false);
    }

    public function reviewTransactionExtractedDisplay(string $field): string
    {
        $value = match ($field) {
            'date' => $this->proposal->date?->toDateString(),
            'description' => $this->proposal->description,
            'counterparty_id', 'counterparty_name' => $this->snapshotValue('name'),
            'counterparty_formal_name' => $this->snapshotValue('formal_name'),
            default => null,
        };

        return $this->stringDisplayValue($value, __('proposals.review.labels.not_specified'));
    }

    public function reviewJournalExtractedDisplay(int $journalProposalId, string $field): string
    {
        $journalProposal = $this->proposal->journalProposals->firstWhere('id', $journalProposalId);

        if (! $journalProposal instanceof JournalProposal) {
            return __('proposals.review.labels.not_specified');
        }

        $value = match ($field) {
            'amount' => $journalProposal->amount,
            'tax_type' => $journalProposal->tax_category,
            'sub_account_id' => $journalProposal->sub_account_name ?? $journalProposal->account_name,
            default => null,
        };

        return $this->stringDisplayValue($value, __('proposals.review.labels.not_specified'));
    }

    public function saveTransactionOverrides(): void
    {
        $this->clearFeedback();

        try {
            $overrides = $this->collectTransactionOverridePayload();
            $clearFields = $this->collectTransactionClearFields();

            $service = app(ProposalReviewService::class);
            $actor = auth()->user();

            if ($overrides !== []) {
                $this->proposal = $service->saveTransactionOverrides($this->proposal, $overrides, $actor);
            }

            if ($clearFields !== []) {
                $this->proposal = $service->clearTransactionOverrides($this->proposal, $clearFields, $actor);
            }

            $this->hydrateForms();
            $this->flashMessage = __('proposals.review.messages.saved');
        } catch (ValidationException $exception) {
            $this->errorMessage = $this->firstValidationMessage($exception);
        }
    }

    public function saveJournalOverrides(int $journalProposalId): void
    {
        $this->clearFeedback();

        $journalProposal = $this->proposal->journalProposals()->findOrFail($journalProposalId);

        try {
            $overrides = $this->collectJournalOverridePayload($journalProposalId);
            $clearFields = $this->collectJournalClearFields($journalProposalId);

            $service = app(ProposalReviewService::class);
            $actor = auth()->user();

            if ($overrides !== []) {
                $service->saveJournalOverrides($journalProposal, $overrides, $actor);
            }

            if ($clearFields !== []) {
                $service->clearJournalOverrides($journalProposal->fresh(), $clearFields, $actor);
            }

            $this->proposal = $this->proposal->fresh();
            $this->hydrateForms();
            $this->flashMessage = __('proposals.review.messages.saved');
        } catch (ValidationException $exception) {
            $this->errorMessage = $this->firstValidationMessage($exception);
        }
    }

    public function approve(): void
    {
        $this->clearFeedback();

        try {
            $this->validateSimplePaymentSourceSelection();
            $this->persistCurrentOverrides();
            $this->proposal = app(ProposalConfirmer::class)->confirm($this->proposal->fresh(), auth()->user());
            $this->hydrateForms();
            $this->dispatch('proposal-finalized', proposalId: $this->proposal->id, outcome: 'approved');
        } catch (ValidationException $exception) {
            $this->errorMessage = $this->firstValidationMessage($exception);
        } catch (Throwable $throwable) {
            $this->errorMessage = $throwable->getMessage();
        }
    }

    public function reject(): void
    {
        $this->clearFeedback();

        try {
            $this->proposal = app(ProposalConfirmer::class)->reject($this->proposal, auth()->user());
            $this->hydrateForms();
            $this->dispatch('proposal-finalized', proposalId: $this->proposal->id, outcome: 'rejected');
        } catch (Throwable $throwable) {
            $this->errorMessage = $throwable->getMessage();
        }
    }

    private function hydrateForms(): void
    {
        $this->proposal->loadMissing(['journalProposals', 'resolvedCounterparty', 'overriddenCounterparty']);

        $this->transactionForm = [
            'date' => [
                'value' => $this->proposal->overridden_date?->toDateString() ?? $this->proposal->date?->toDateString(),
                'is_overridden' => (bool) $this->proposal->date_is_overridden,
            ],
            'description' => [
                'value' => $this->proposal->description_is_overridden
                    ? $this->proposal->overridden_description
                    : $this->proposal->description,
                'is_overridden' => (bool) $this->proposal->description_is_overridden,
            ],
            'counterparty_id' => [
                'value' => $this->proposal->counterparty_id_is_overridden
                    ? $this->proposal->overridden_counterparty_id
                    : $this->proposal->resolved_counterparty_id,
                'is_overridden' => (bool) $this->proposal->counterparty_id_is_overridden,
            ],
            'counterparty_name' => [
                'value' => $this->proposal->counterparty_name_is_overridden
                    ? $this->proposal->overridden_counterparty_name
                    : ($this->snapshotValue('name')),
                'is_overridden' => (bool) $this->proposal->counterparty_name_is_overridden,
            ],
            'counterparty_formal_name' => [
                'value' => $this->proposal->counterparty_formal_name_is_overridden
                    ? $this->proposal->overridden_counterparty_formal_name
                    : $this->snapshotValue('formal_name'),
                'is_overridden' => (bool) $this->proposal->counterparty_formal_name_is_overridden,
            ],
            'counterparty_invoice_number' => [
                'value' => $this->proposal->counterparty_invoice_number_is_overridden
                    ? $this->proposal->overridden_counterparty_invoice_number
                    : $this->snapshotValue('invoice_number'),
                'is_overridden' => (bool) $this->proposal->counterparty_invoice_number_is_overridden,
            ],
            'counterparty_invoice_status' => [
                'value' => $this->proposal->counterparty_invoice_status_is_overridden
                    ? $this->proposal->overridden_counterparty_invoice_status
                    : $this->snapshotValue('invoice_status'),
                'is_overridden' => (bool) $this->proposal->counterparty_invoice_status_is_overridden,
            ],
        ];

        $this->journalForms = [];

        foreach ($this->proposal->journalProposals->sortBy('line_order') as $journalProposal) {
            $this->journalForms[$journalProposal->id] = [
                'side' => [
                    'value' => $journalProposal->side_is_overridden
                        ? $journalProposal->overridden_side
                        : $journalProposal->side,
                    'is_overridden' => (bool) $journalProposal->side_is_overridden,
                ],
                'sub_account_id' => [
                    'value' => $journalProposal->sub_account_id_is_overridden
                        ? $journalProposal->overridden_sub_account_id
                        : $journalProposal->resolved_sub_account_id,
                    'is_overridden' => (bool) $journalProposal->sub_account_id_is_overridden,
                ],
                'tax_type' => [
                    'value' => $journalProposal->tax_type_is_overridden
                        ? $journalProposal->overridden_tax_type
                        : $journalProposal->resolved_tax_type,
                    'is_overridden' => (bool) $journalProposal->tax_type_is_overridden,
                ],
                'amount' => [
                    'value' => $journalProposal->amount_is_overridden
                        ? $journalProposal->overridden_amount
                        : $journalProposal->amount,
                    'is_overridden' => (bool) $journalProposal->amount_is_overridden,
                ],
            ];
        }

        $subAccountMeta = $this->subAccountMeta();

        $this->selectedProposalCategory = $this->inferProposalCategoryValue($subAccountMeta);
        $this->counterpartyResolutionMode = $this->inferCounterpartyResolutionMode();
        $this->revenueWithholding = $this->revenueWithholdingEnabled($this->revenueJournalContext($subAccountMeta));
    }

    private function snapshotValue(string $key): ?string
    {
        $snapshot = is_array($this->proposal->counterparty_snapshot)
            ? $this->proposal->counterparty_snapshot
            : [];

        $value = $snapshot[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function collectTransactionOverridePayload(): array
    {
        $payload = [];

        foreach ($this->transactionForm as $field => $entry) {
            if (! ($entry['is_overridden'] ?? false)) {
                continue;
            }

            $payload[$field] = $this->normalizeFormValue($field, $entry['value'] ?? null);
        }

        return $payload;
    }

    /**
     * @return list<string>
     */
    private function collectTransactionClearFields(): array
    {
        $fields = [];

        foreach ($this->transactionForm as $field => $entry) {
            if ($entry['is_overridden'] ?? false) {
                continue;
            }

            if ($this->transactionFieldIsPersistedOverride($field)) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    private function transactionFieldIsPersistedOverride(string $field): bool
    {
        return match ($field) {
            'date' => (bool) $this->proposal->date_is_overridden,
            'description' => (bool) $this->proposal->description_is_overridden,
            'counterparty_id' => (bool) $this->proposal->counterparty_id_is_overridden,
            'counterparty_name' => (bool) $this->proposal->counterparty_name_is_overridden,
            'counterparty_formal_name' => (bool) $this->proposal->counterparty_formal_name_is_overridden,
            'counterparty_invoice_number' => (bool) $this->proposal->counterparty_invoice_number_is_overridden,
            'counterparty_invoice_status' => (bool) $this->proposal->counterparty_invoice_status_is_overridden,
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function collectJournalOverridePayload(int $journalProposalId): array
    {
        $form = $this->journalForms[$journalProposalId] ?? [];
        $payload = [];

        foreach ($form as $field => $entry) {
            if (! ($entry['is_overridden'] ?? false)) {
                continue;
            }

            $payload[$field] = $this->normalizeJournalFormValue($field, $entry['value'] ?? null);
        }

        return $payload;
    }

    /**
     * @return list<string>
     */
    private function collectJournalClearFields(int $journalProposalId): array
    {
        $form = $this->journalForms[$journalProposalId] ?? [];
        $journalProposal = $this->proposal->journalProposals->firstWhere('id', $journalProposalId);

        if ($journalProposal === null) {
            return [];
        }

        $fields = [];

        foreach ($form as $field => $entry) {
            if ($entry['is_overridden'] ?? false) {
                continue;
            }

            if ($this->journalFieldIsPersistedOverride($journalProposal, $field)) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    private function journalFieldIsPersistedOverride(JournalProposal $journalProposal, string $field): bool
    {
        return match ($field) {
            'side' => (bool) $journalProposal->side_is_overridden,
            'sub_account_id' => (bool) $journalProposal->sub_account_id_is_overridden,
            'tax_type' => (bool) $journalProposal->tax_type_is_overridden,
            'amount' => (bool) $journalProposal->amount_is_overridden,
            default => false,
        };
    }

    private function normalizeFormValue(string $field, mixed $value): mixed
    {
        if ($field === 'counterparty_id') {
            return $value === '' || $value === null ? null : (int) $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            return $trimmed === '' ? null : $trimmed;
        }

        return $value;
    }

    private function normalizeJournalFormValue(string $field, mixed $value): mixed
    {
        return match ($field) {
            'sub_account_id' => $value === '' || $value === null ? null : (int) $value,
            'amount' => $value === '' || $value === null ? null : (int) $value,
            default => is_string($value) && trim($value) === '' ? null : $value,
        };
    }

    /**
     * @return array<int, string>
     */
    private function counterpartyOptions(): array
    {
        $businessUnit = $this->proposal->resolveBusinessUnit();

        return Counterparty::query()
            ->where('business_unit_id', $businessUnit->id)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function subAccountOptions(): array
    {
        return collect($this->subAccountMeta())
            ->mapWithKeys(fn (array $meta, int $id) => [$id => $meta['label']])
            ->all();
    }

    /**
     * @return Collection<int, Account>
     */
    private function paymentSourceAccounts(): Collection
    {
        return $this->proposal
            ->resolveBusinessUnit()
            ->paymentSourceGroups(BusinessUnit::PAYMENT_ACCOUNT_PRESET_PAYMENT);
    }

    /**
     * @return array<int, string>
     */
    private function paymentSourceOptions(): array
    {
        return $this->paymentSourceAccounts()
            ->flatMap(fn ($account) => $account->subAccounts)
            ->mapWithKeys(fn ($subAccount) => [$subAccount->id => $subAccount->displayName])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function taxTypeOptions(): array
    {
        return JournalEntry::USER_SELECTABLE_TAX_TYPES;
    }

    /**
     * @return array<string, string>
     */
    private function standardSimpleTaxOptions(): array
    {
        $translationPrefix = $this->selectedProposalCategory === 'purchase'
            ? 'transactions.purchase_form.tax_options.'
            : 'transactions.expense_form.tax_options.';

        return [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10 => __($translationPrefix.'10'),
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8 => __($translationPrefix.'8'),
            JournalEntry::TAX_TYPE_EXEMPT => __($translationPrefix.'exempt'),
        ];
    }

    /**
     * @return array{
     *     standard: array<int, string>,
     *     expanded: array<int, string>,
     *     unclassified: array<int, string>
     * }
     */
    private function expenseReviewSubAccountOptions(): array
    {
        $groups = $this->proposal->resolveBusinessUnit()->expenseSubAccountGroups();

        return [
            'standard' => $groups['standard']
                ->mapWithKeys(fn (SubAccount $subAccount) => [$subAccount->id => $subAccount->displayName()])
                ->all(),
            'expanded' => $groups['expanded']
                ->mapWithKeys(fn (SubAccount $subAccount) => [$subAccount->id => $subAccount->displayName()])
                ->all(),
            'unclassified' => $groups['unclassified']
                ->mapWithKeys(fn (SubAccount $subAccount) => [$subAccount->id => $subAccount->displayName()])
                ->all(),
        ];
    }

    private function persistCurrentOverrides(): void
    {
        $this->validateRevenueWithholdingSelection();

        DB::transaction(function (): void {
            $service = app(ProposalReviewService::class);
            $actor = auth()->user();

            $transactionOverrides = $this->collectTransactionOverridePayload();
            $transactionClearFields = $this->collectTransactionClearFields();

            if ($transactionOverrides !== []) {
                $this->proposal = $service->saveTransactionOverrides($this->proposal, $transactionOverrides, $actor);
            }

            if ($transactionClearFields !== []) {
                $this->proposal = $service->clearTransactionOverrides($this->proposal->fresh(), $transactionClearFields, $actor);
            }

            foreach (array_keys($this->journalForms) as $journalProposalId) {
                $journalProposal = $this->proposal->journalProposals()->findOrFail($journalProposalId);
                $journalOverrides = $this->collectJournalOverridePayload($journalProposalId);
                $journalClearFields = $this->collectJournalClearFields($journalProposalId);

                if ($journalOverrides !== []) {
                    $service->saveJournalOverrides($journalProposal, $journalOverrides, $actor);
                }

                if ($journalClearFields !== []) {
                    $service->clearJournalOverrides($journalProposal->fresh(), $journalClearFields, $actor);
                }
            }

            $this->proposal = $this->proposal->fresh();
        });
    }

    private function hasAnyOverrides(): bool
    {
        foreach ($this->transactionForm as $entry) {
            if (($entry['is_overridden'] ?? false) === true) {
                return true;
            }
        }

        foreach ($this->journalForms as $journalForm) {
            foreach ($journalForm as $entry) {
                if (($entry['is_overridden'] ?? false) === true) {
                    return true;
                }
            }
        }

        return false;
    }

    private function syncTransactionOverrideState(string $field): void
    {
        if (! isset($this->transactionForm[$field])) {
            return;
        }

        $currentValue = $this->normalizeFormValue($field, $this->transactionForm[$field]['value'] ?? null);
        $baseValue = $this->normalizeFormValue($field, $this->transactionBaseValue($field));

        $this->transactionForm[$field]['is_overridden'] = $currentValue !== $baseValue;
    }

    private function syncJournalOverrideState(int $journalProposalId, string $field): void
    {
        if (! isset($this->journalForms[$journalProposalId][$field])) {
            return;
        }

        $currentValue = $this->normalizeJournalFormValue($field, $this->journalForms[$journalProposalId][$field]['value'] ?? null);
        $baseValue = $this->normalizeJournalFormValue($field, $this->journalBaseValue($journalProposalId, $field));

        $this->journalForms[$journalProposalId][$field]['is_overridden'] = $currentValue !== $baseValue;
    }

    private function transactionBaseValue(string $field): mixed
    {
        return match ($field) {
            'date' => $this->proposal->date?->toDateString(),
            'description' => $this->proposal->description,
            'counterparty_id' => $this->proposal->resolved_counterparty_id,
            'counterparty_name' => $this->snapshotValue('name'),
            'counterparty_formal_name' => $this->snapshotValue('formal_name'),
            'counterparty_invoice_number' => $this->snapshotValue('invoice_number'),
            'counterparty_invoice_status' => $this->snapshotValue('invoice_status'),
            default => null,
        };
    }

    private function journalBaseValue(int $journalProposalId, string $field): mixed
    {
        $journalProposal = $this->proposal->journalProposals->firstWhere('id', $journalProposalId);

        if (! $journalProposal instanceof JournalProposal) {
            return null;
        }

        return match ($field) {
            'side' => $journalProposal->side,
            'sub_account_id' => $journalProposal->resolved_sub_account_id,
            'tax_type' => $journalProposal->resolved_tax_type,
            'amount' => $journalProposal->amount,
            default => null,
        };
    }

    private function stringDisplayValue(mixed $value, string $fallback): string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (! is_string($value)) {
            return $fallback;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? $fallback : $trimmed;
    }

    /**
     * @param  array<string, mixed>  $reviewView
     * @return array{label: string, tone: string}
     */
    private function counterpartyRegistrationState(array $reviewView): array
    {
        $counterpartyId = $reviewView['counterparty']['id']['value'] ?? null;
        $counterpartyName = $this->normalizeText($this->transactionForm['counterparty_name']['value'] ?? null)
            ?? $this->normalizeText($reviewView['counterparty']['name']['display_value'] ?? null);

        if (is_int($counterpartyId)) {
            return ['label' => __('proposals.review.counterparty_states.registered'), 'tone' => 'success'];
        }

        if ($counterpartyName !== null) {
            return ['label' => __('proposals.review.counterparty_states.create_new'), 'tone' => 'warning'];
        }

        return ['label' => __('proposals.review.counterparty_states.none'), 'tone' => 'neutral'];
    }

    private function counterpartyHasInformation(): bool
    {
        return $this->normalizeText($this->transactionForm['counterparty_name']['value'] ?? null) !== null
            || $this->normalizeText($this->transactionForm['counterparty_formal_name']['value'] ?? null) !== null
            || $this->normalizeText($this->transactionForm['counterparty_invoice_number']['value'] ?? null) !== null
            || $this->normalizeText($this->transactionForm['counterparty_invoice_status']['value'] ?? null) !== null;
    }

    private function inferCounterpartyResolutionMode(): string
    {
        $counterpartyId = $this->transactionForm['counterparty_id']['value'] ?? null;

        if ($counterpartyId !== null && $counterpartyId !== '') {
            return 'existing';
        }

        if ($this->counterpartyHasInformation()) {
            return 'new';
        }

        return 'existing';
    }

    /**
     * @return array<string, string>
     */
    private function counterpartyResolutionModeOptions(): array
    {
        if ($this->counterpartyHasInformation()) {
            return [
                'existing' => __('proposals.review.counterparty_modes.match_existing'),
                'new' => __('proposals.review.counterparty_modes.register_new'),
            ];
        }

        return [
            'existing' => __('proposals.review.counterparty_modes.select_existing'),
            'new' => __('proposals.review.counterparty_modes.input_new'),
        ];
    }

    /**
     * @param  array<int, array{label: string, account_name: string, account_type: string}>  $subAccountMeta
     */
    private function inferProposalCategoryValue(array $subAccountMeta): string
    {
        if ($this->isRevenueProposal($subAccountMeta)) {
            return 'revenue';
        }

        foreach ($this->proposal->journalProposals->sortBy('line_order') as $journalProposal) {
            $subAccountId = $this->currentJournalSubAccountId((int) $journalProposal->id, $journalProposal);
            $accountMeta = $subAccountId === null ? null : ($subAccountMeta[$subAccountId] ?? null);
            $accountName = $accountMeta['account_name'] ?? $journalProposal->account_name;

            if ($accountName === '仕入金額') {
                return 'purchase';
            }
        }

        return 'expense';
    }

    /**
     * @param  array<int, array{label: string, account_name: string, account_type: string}>  $subAccountMeta
     */
    private function isRevenueProposal(array $subAccountMeta): bool
    {
        foreach ($this->proposal->journalProposals->sortBy('line_order') as $journalProposal) {
            $subAccountId = $this->currentJournalSubAccountId((int) $journalProposal->id, $journalProposal);
            $accountMeta = $subAccountId === null ? null : ($subAccountMeta[$subAccountId] ?? null);
            $accountName = $accountMeta['account_name'] ?? $journalProposal->account_name;
            $accountType = $accountMeta['account_type'] ?? null;

            if ($journalProposal->side === JournalProposal::SIDE_CREDIT
                && ($accountType === Account::TYPE_REVENUE || $accountName === '売上高')) {
                return true;
            }
        }

        return false;
    }

    private function currentJournalSubAccountId(int $journalProposalId, JournalProposal $journalProposal): ?int
    {
        $formEntry = $this->journalForms[$journalProposalId]['sub_account_id'] ?? null;

        if (($formEntry['is_overridden'] ?? false) === true) {
            $value = $formEntry['value'] ?? null;

            return $value === '' || $value === null ? null : (int) $value;
        }

        return $journalProposal->resolved_sub_account_id;
    }

    /**
     * @return array<int, array{label: string, account_name: string, account_type: string}>
     */
    private function subAccountMeta(): array
    {
        $businessUnit = $this->proposal->resolveBusinessUnit();

        return SubAccount::query()
            ->with('account')
            ->whereIn('account_id', Account::query()->where('business_unit_id', $businessUnit->id)->select('id'))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (SubAccount $subAccount) => [
                $subAccount->id => [
                    'label' => $subAccount->displayName(),
                    'account_name' => (string) $subAccount->account?->name,
                    'account_type' => (string) $subAccount->account?->type,
                ],
            ])
            ->all();
    }

    private function normalizeText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<string, string>
     */
    private function standardProposalCategoryOptions(): array
    {
        return [
            'expense' => __('proposals.review.journal_categories.expense'),
            'purchase' => __('proposals.review.journal_categories.purchase'),
        ];
    }

    /**
     * @return array{standard: array<int, SubAccount>, owner_draw: array<int, SubAccount>, special: array<int, SubAccount>}
     */
    private function revenueReceiptSubAccountGroups(): array
    {
        $groups = $this->proposal->resolveBusinessUnit()->transactionEntryReceiptSubAccountGroups();

        return [
            'standard' => $groups['standard']->all(),
            'owner_draw' => $groups['owner_draw']->all(),
            'special' => $groups['special']->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function revenueTaxOptions(): array
    {
        return [
            JournalEntry::TAX_TYPE_TAXABLE_SALES_10 => __('transactions.revenue_form.tax_options.'.RevenueFormStandard::TAX_OPTION_10),
            JournalEntry::TAX_TYPE_TAXABLE_SALES_8 => __('transactions.revenue_form.tax_options.'.RevenueFormStandard::TAX_OPTION_8),
        ];
    }

    /**
     * @param  array<int, array{label: string, account_name: string, account_type: string}>  $subAccountMeta
     * @return array{
     *     enabled: bool,
     *     receipt_journal_id: ?int,
     *     credit_journal_id: ?int,
     *     withholding_journal_id: ?int,
     * }
     */
    private function revenueJournalContext(array $subAccountMeta): array
    {
        if (! $this->isRevenueProposal($subAccountMeta)) {
            return [
                'enabled' => false,
                'receipt_journal_id' => null,
                'credit_journal_id' => null,
                'withholding_journal_id' => null,
            ];
        }

        $creditJournal = $this->proposal->journalProposals
            ->firstWhere('side', JournalProposal::SIDE_CREDIT);
        $debitJournals = $this->proposal->journalProposals
            ->where('side', JournalProposal::SIDE_DEBIT)
            ->sortBy('line_order')
            ->values();

        if (! $creditJournal instanceof JournalProposal || $debitJournals->isEmpty()) {
            return [
                'enabled' => false,
                'receipt_journal_id' => null,
                'credit_journal_id' => null,
                'withholding_journal_id' => null,
            ];
        }

        if ($this->proposal->journalProposals->count() === 2 && $debitJournals->count() === 1) {
            return [
                'enabled' => true,
                'receipt_journal_id' => (int) $debitJournals->first()->id,
                'credit_journal_id' => (int) $creditJournal->id,
                'withholding_journal_id' => null,
            ];
        }

        if ($this->proposal->journalProposals->count() !== 3 || $debitJournals->count() !== 2) {
            return [
                'enabled' => false,
                'receipt_journal_id' => null,
                'credit_journal_id' => null,
                'withholding_journal_id' => null,
            ];
        }

        $withholdingJournal = $debitJournals
            ->first(fn (JournalProposal $journalProposal): bool => $this->isRevenueWithholdingJournal($journalProposal));
        $receiptJournal = $debitJournals
            ->first(fn (JournalProposal $journalProposal): bool => ! $this->isRevenueWithholdingJournal($journalProposal));

        if (! $withholdingJournal instanceof JournalProposal || ! $receiptJournal instanceof JournalProposal) {
            return [
                'enabled' => false,
                'receipt_journal_id' => null,
                'credit_journal_id' => null,
                'withholding_journal_id' => null,
            ];
        }

        return [
            'enabled' => true,
            'receipt_journal_id' => (int) $receiptJournal->id,
            'credit_journal_id' => (int) $creditJournal->id,
            'withholding_journal_id' => (int) $withholdingJournal->id,
        ];
    }

    private function syncSimpleAmountForms(string $name, mixed $value): void
    {
        $pair = $this->simpleJournalPair();

        if ($pair === null) {
            return;
        }

        [$debitJournalId, $creditJournalId] = $pair;

        if ($name === "journalForms.{$debitJournalId}.amount.value" || $name === "journalForms.{$creditJournalId}.amount.value") {
            $this->journalForms[$debitJournalId]['amount']['value'] = $value;
            $this->journalForms[$creditJournalId]['amount']['value'] = $value;
            $this->syncJournalOverrideState($debitJournalId, 'amount');
            $this->syncJournalOverrideState($creditJournalId, 'amount');
        }

        if ($name === "journalForms.{$debitJournalId}.amount.is_overridden" || $name === "journalForms.{$creditJournalId}.amount.is_overridden") {
            $isOverridden = (bool) $value;
            $this->journalForms[$debitJournalId]['amount']['is_overridden'] = $isOverridden;
            $this->journalForms[$creditJournalId]['amount']['is_overridden'] = $isOverridden;
        }
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function simpleJournalPair(): ?array
    {
        if ($this->proposal->journalProposals->count() !== 2) {
            return null;
        }

        $debitJournal = $this->proposal->journalProposals->firstWhere('side', JournalProposal::SIDE_DEBIT);
        $creditJournal = $this->proposal->journalProposals->firstWhere('side', JournalProposal::SIDE_CREDIT);

        if (! $debitJournal instanceof JournalProposal || ! $creditJournal instanceof JournalProposal) {
            return null;
        }

        return [(int) $debitJournal->id, (int) $creditJournal->id];
    }

    /**
     * @param  array<string, mixed>  $reviewView
     * @param  array<int, array{label: string, account_name: string, account_type: string}>  $subAccountMeta
     * @return array{
     *     enabled: bool,
     *     debit_journal_id: ?int,
     *     credit_journal_id: ?int,
     * }
     */
    private function standardSimpleReviewContext(array $reviewView, array $subAccountMeta): array
    {
        if ($this->isRevenueProposal($subAccountMeta)) {
            return [
                'enabled' => false,
                'debit_journal_id' => null,
                'credit_journal_id' => null,
            ];
        }

        $pair = $this->simpleJournalPair();

        if ($pair === null) {
            return [
                'enabled' => false,
                'debit_journal_id' => null,
                'credit_journal_id' => null,
            ];
        }

        return [
            'enabled' => true,
            'debit_journal_id' => $pair[0],
            'credit_journal_id' => $pair[1],
        ];
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function standardSimpleJournalPair(): ?array
    {
        if ($this->isRevenueProposal($this->subAccountMeta())) {
            return null;
        }

        return $this->simpleJournalPair();
    }

    private function defaultPurchaseReviewSubAccountId(): ?int
    {
        return $this->proposal->resolveBusinessUnit()->defaultPurchaseSubAccount()?->id;
    }

    private function defaultExpenseReviewSubAccountId(int $debitJournalId): ?int
    {
        $journalProposal = $this->proposal->journalProposals->firstWhere('id', $debitJournalId);

        if ($journalProposal instanceof JournalProposal && $journalProposal->resolved_sub_account_id !== null) {
            $meta = $this->subAccountMeta()[$journalProposal->resolved_sub_account_id] ?? null;

            if (($meta['account_type'] ?? null) === Account::TYPE_EXPENSE
                && ($meta['account_name'] ?? null) !== '仕入金額') {
                return (int) $journalProposal->resolved_sub_account_id;
            }
        }

        $groups = $this->proposal->resolveBusinessUnit()->expenseSubAccountGroups();

        return $groups['unclassified']->first()?->id
            ?? $groups['standard']->first()?->id
            ?? $groups['expanded']->first()?->id
            ?? null;
    }

    private function clearFeedback(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    private function validateSimplePaymentSourceSelection(): void
    {
        $pair = $this->standardSimpleJournalPair();

        if ($pair === null) {
            return;
        }

        [, $creditJournalId] = $pair;
        $selectedSubAccountId = $this->journalForms[$creditJournalId]['sub_account_id']['value'] ?? null;

        if ($selectedSubAccountId === null || $selectedSubAccountId === '') {
            throw ValidationException::withMessages([
                'journal_proposals' => [__('proposals.validation.payment_source_sub_account_required')],
            ]);
        }

        if (! array_key_exists((int) $selectedSubAccountId, $this->paymentSourceOptions())) {
            throw ValidationException::withMessages([
                'journal_proposals' => [__('proposals.validation.payment_source_sub_account_required')],
            ]);
        }
    }

    private function syncRevenueWithholdingForms(string $name): void
    {
        $context = $this->revenueJournalContext($this->subAccountMeta());
        $withholdingJournalId = $context['withholding_journal_id'];

        if (! $context['enabled'] || $withholdingJournalId === null) {
            return;
        }

        $creditAmountField = 'journalForms.'.$context['credit_journal_id'].'.amount.value';
        $withholdingAmountField = 'journalForms.'.$withholdingJournalId.'.amount.value';

        if (! in_array($name, [$creditAmountField, $withholdingAmountField, 'revenueWithholding'], true)) {
            return;
        }

        if ($name === 'revenueWithholding') {
            if ($this->revenueWithholding) {
                $currentWithholdingAmount = (int) ($this->journalForms[$withholdingJournalId]['amount']['value'] ?? 0);

                if ($currentWithholdingAmount <= 0) {
                    $this->journalForms[$withholdingJournalId]['amount']['value'] = $this->revenueWithholdingBaseAmount($withholdingJournalId);
                }
            } else {
                $this->journalForms[$withholdingJournalId]['amount']['value'] = 0;
            }

            $this->syncJournalOverrideState($withholdingJournalId, 'amount');
        }

        $creditAmount = max(0, (int) ($this->journalForms[$context['credit_journal_id']]['amount']['value'] ?? 0));
        $withholdingAmount = $this->revenueWithholding
            ? max(0, (int) ($this->journalForms[$withholdingJournalId]['amount']['value'] ?? 0))
            : 0;

        $this->journalForms[$context['receipt_journal_id']]['amount']['value'] = max(0, $creditAmount - $withholdingAmount);
        $this->syncJournalOverrideState($context['receipt_journal_id'], 'amount');
        $this->syncJournalOverrideState($withholdingJournalId, 'amount');
    }

    private function revenueWithholdingEnabled(array $context): bool
    {
        $withholdingJournalId = $context['withholding_journal_id'];

        if (! $context['enabled'] || $withholdingJournalId === null) {
            return false;
        }

        return (int) ($this->journalForms[$withholdingJournalId]['amount']['value'] ?? 0) > 0;
    }

    private function revenueWithholdingBaseAmount(int $withholdingJournalId): int
    {
        $baseAmount = (int) ($this->journalBaseValue($withholdingJournalId, 'amount') ?? 0);

        if ($baseAmount > 0) {
            return $baseAmount;
        }

        return max(0, (int) (data_get($this->proposal->receipt_metadata, 'withholding_tax') ?? 0));
    }

    private function validateRevenueWithholdingSelection(): void
    {
        $context = $this->revenueJournalContext($this->subAccountMeta());
        $withholdingJournalId = $context['withholding_journal_id'];

        if (! $context['enabled'] || $withholdingJournalId === null || ! $this->revenueWithholding) {
            return;
        }

        $creditAmount = (int) ($this->journalForms[$context['credit_journal_id']]['amount']['value'] ?? 0);
        $withholdingAmount = (int) ($this->journalForms[$withholdingJournalId]['amount']['value'] ?? 0);

        if ($withholdingAmount <= 0) {
            throw ValidationException::withMessages([
                'revenue_withholding' => [__('transactions.revenue_form.errors.withholding_amount_required')],
            ]);
        }

        if ($withholdingAmount >= $creditAmount) {
            throw ValidationException::withMessages([
                'revenue_withholding' => [__('transactions.revenue_form.errors.withholding_amount_too_large')],
            ]);
        }
    }

    private function isRevenueWithholdingJournal(JournalProposal $journalProposal): bool
    {
        if ($journalProposal->side !== JournalProposal::SIDE_DEBIT) {
            return false;
        }

        return $journalProposal->sub_account_name === '源泉徴収'
            || $journalProposal->account_name === '事業主貸';
    }

    private function firstValidationMessage(ValidationException $exception): string
    {
        foreach ($exception->errors() as $messages) {
            foreach ($messages as $message) {
                return $message;
            }
        }

        return $exception->getMessage();
    }
}
