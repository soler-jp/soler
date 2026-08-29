<?php

namespace App\Livewire\Pages;

use App\Models\Account;
use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\SubAccount;
use App\Models\TransactionProposal;
use App\Services\ProposalConfirmer;
use App\Services\ProposalReviewService;
use App\Support\InvoiceRegistrationStatus;
use Illuminate\Contracts\View\View;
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

    public function mount(TransactionProposal $proposal): void
    {
        $this->proposal = $proposal;
        $this->hydrateForms();
    }

    public function render(): View
    {
        $view = app(ProposalReviewService::class)->build($this->proposal, auth()->user());

        return view('livewire.pages.proposal-review', [
            'reviewView' => $view,
            'counterpartyOptions' => $this->counterpartyOptions(),
            'subAccountOptions' => $this->subAccountOptions(),
            'taxTypeOptions' => $this->taxTypeOptions(),
            'invoiceStatusOptions' => InvoiceRegistrationStatus::VALUES,
            'sideOptions' => JournalProposal::SIDES,
            'isFinalized' => $this->proposal->status !== TransactionProposal::STATUS_UNREVIEWED,
        ]);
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
            $this->proposal = app(ProposalConfirmer::class)->confirm($this->proposal, auth()->user());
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
        $businessUnit = $this->proposal->resolveBusinessUnit();

        return SubAccount::query()
            ->whereIn('account_id', Account::query()->where('business_unit_id', $businessUnit->id)->select('id'))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (SubAccount $subAccount) => [$subAccount->id => $subAccount->displayName()])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function taxTypeOptions(): array
    {
        return JournalEntry::USER_SELECTABLE_TAX_TYPES;
    }

    private function clearFeedback(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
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
