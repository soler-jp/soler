<?php

namespace App\Livewire\Counterparties;

use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;
use LogicException;

class Manage extends Component
{
    public array $form = [
        'name' => '',
        'registration_number' => '',
        'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN,
        'notes' => '',
    ];

    public ?int $editingId = null;

    public array $editForm = [
        'name' => '',
        'registration_number' => '',
        'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN,
        'notes' => '',
    ];

    /**
     * @var list<int>
     */
    public array $viewingTransactionsIds = [];

    public ?string $noticeMessage = null;

    public function create(): void
    {
        $actor = $this->currentUser();
        $unit = $actor->selectedBusinessUnitOrFail();

        $this->form['name'] = trim((string) $this->form['name']);
        $this->form['notes'] = trim((string) $this->form['notes']);

        if (! $this->normalizeRegistrationNumberField('form.registration_number')) {
            return;
        }

        $validated = $this->validate([
            'form.name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, callable $fail) use ($unit): void {
                    if ($unit->counterparties()->where('name', $value)->exists()) {
                        $fail(__('counterparties.validation.name_duplicated'));
                    }
                },
            ],
            'form.registration_number' => ['nullable', 'string', 'max:20'],
            'form.qualification_status' => ['required', 'in:'.implode(',', Counterparty::QUALIFICATION_STATUSES)],
            'form.notes' => ['nullable', 'string'],
        ], attributes: $this->translatedAttributes())['form'];

        $unit->counterparties()->create([
            'name' => $validated['name'],
            'registration_number' => $validated['registration_number'] ?: null,
            'qualification_status' => $validated['qualification_status'],
            'notes' => $validated['notes'] ?: null,
        ]);

        $this->form = [
            'name' => '',
            'registration_number' => '',
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN,
            'notes' => '',
        ];

        $this->noticeMessage = __('counterparties.notices.created');
    }

    public function edit(int $counterpartyId): void
    {
        $counterparty = $this->findCounterparty($counterpartyId);

        $this->editingId = $counterparty->id;
        $this->editForm = [
            'name' => $counterparty->name,
            'registration_number' => (string) ($counterparty->registration_number ?? ''),
            'qualification_status' => $counterparty->qualification_status,
            'notes' => (string) ($counterparty->notes ?? ''),
        ];
        $this->resetErrorBag();
        $this->noticeMessage = null;
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->resetErrorBag();
    }

    public function update(): void
    {
        if ($this->editingId === null) {
            return;
        }

        $actor = $this->currentUser();
        $unit = $actor->selectedBusinessUnitOrFail();
        $counterparty = $this->findCounterparty($this->editingId);

        $this->editForm['name'] = trim((string) $this->editForm['name']);
        $this->editForm['notes'] = trim((string) $this->editForm['notes']);

        if (! $this->normalizeRegistrationNumberField('editForm.registration_number')) {
            return;
        }

        $newStatus = (string) ($this->editForm['qualification_status'] ?? '');

        if (
            $newStatus === Counterparty::QUALIFICATION_STATUS_UNKNOWN
            && $counterparty->qualification_status !== Counterparty::QUALIFICATION_STATUS_UNKNOWN
        ) {
            $this->addError('editForm.qualification_status', __('counterparties.validation.qualification_unknown_forbidden'));

            return;
        }

        $counterpartyId = $counterparty->id;

        $validated = $this->validate([
            'editForm.name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, callable $fail) use ($unit, $counterpartyId): void {
                    $exists = $unit->counterparties()
                        ->where('name', $value)
                        ->where('id', '!=', $counterpartyId)
                        ->exists();

                    if ($exists) {
                        $fail(__('counterparties.validation.name_duplicated'));
                    }
                },
            ],
            'editForm.registration_number' => ['nullable', 'string', 'max:20'],
            'editForm.qualification_status' => ['required', 'in:'.implode(',', Counterparty::QUALIFICATION_STATUSES)],
            'editForm.notes' => ['nullable', 'string'],
        ], attributes: $this->translatedAttributes(prefix: 'editForm'))['editForm'];

        $counterparty->fill([
            'name' => $validated['name'],
            'registration_number' => $validated['registration_number'] ?: null,
            'notes' => $validated['notes'] ?: null,
        ]);

        $statusChanged = $counterparty->qualification_status !== $validated['qualification_status'];

        if ($statusChanged) {
            $counterparty->save();
            $counterparty->setQualificationStatus($validated['qualification_status'], $actor);
        } else {
            $counterparty->save();
        }

        $this->editingId = null;
        $this->noticeMessage = __('counterparties.notices.updated');
    }

    public function delete(int $counterpartyId): void
    {
        $counterparty = $this->findCounterparty($counterpartyId);

        $counterparty->delete();

        $this->editingId = $this->editingId === $counterpartyId ? null : $this->editingId;
        $this->viewingTransactionsIds = array_values(array_filter(
            $this->viewingTransactionsIds,
            static fn (int $id): bool => $id !== $counterpartyId,
        ));
        $this->noticeMessage = __('counterparties.notices.deleted');
    }

    public function viewTransactions(int $counterpartyId): void
    {
        $this->findCounterparty($counterpartyId);

        if (! in_array($counterpartyId, $this->viewingTransactionsIds, true)) {
            $this->viewingTransactionsIds[] = $counterpartyId;
        }

        $this->noticeMessage = null;
    }

    public function closeTransactions(int $counterpartyId): void
    {
        $this->viewingTransactionsIds = array_values(array_filter(
            $this->viewingTransactionsIds,
            static fn (int $id): bool => $id !== $counterpartyId,
        ));
    }

    public function render(): View
    {
        $unit = $this->currentUser()->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;

        if ($fiscalYear === null) {
            throw new LogicException('Counterparties\Manage は会計年度が選択されている前提です。');
        }

        $counterparties = $unit->counterparties()
            ->withCount([
                'transactions as transactions_count' => fn ($query) => $query
                    ->where('fiscal_year_id', $fiscalYear->id)
                    ->where('is_active', true)
                    ->where('is_planned', false),
                'recurringTransactionPlans as recurring_transaction_plans_count' => fn ($query) => $query
                    ->where('is_active', true),
            ])
            ->orderBy('name')
            ->get();

        $visibleCounterpartyIds = $counterparties->pluck('id')->all();
        $this->viewingTransactionsIds = array_values(array_filter(
            $this->viewingTransactionsIds,
            static fn (int $id): bool => in_array($id, $visibleCounterpartyIds, true),
        ));

        $transactionRowsByCounterparty = collect($this->viewingTransactionsIds)
            ->mapWithKeys(fn (int $id): array => [$id => $this->loadTransactionRows($id, $fiscalYear->id)]);

        return view('livewire.counterparties.manage', [
            'counterparties' => $counterparties,
            'qualificationStatuses' => $this->qualificationStatusOptions(),
            'transactionRowsByCounterparty' => $transactionRowsByCounterparty,
            'currentFiscalYear' => $fiscalYear,
        ]);
    }

    /**
     * @return Collection<int, array{
     *     id: int,
     *     date: string,
     *     fiscal_year: ?int,
     *     description: string,
     *     debit: string,
     *     credit: string,
     *     amount: int
     * }>
     */
    private function loadTransactionRows(int $counterpartyId, int $fiscalYearId): Collection
    {
        $transactions = Transaction::query()
            ->where('counterparty_id', $counterpartyId)
            ->where('fiscal_year_id', $fiscalYearId)
            ->where('is_active', true)
            ->where('is_planned', false)
            ->with(['journalEntries.subAccount.account', 'fiscalYear'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        return $transactions->map(function (Transaction $transaction): array {
            $debitEntries = $transaction->journalEntries->where('type', JournalEntry::TYPE_DEBIT);
            $creditEntries = $transaction->journalEntries->where('type', JournalEntry::TYPE_CREDIT);

            $amount = (int) $debitEntries->sum(fn (JournalEntry $entry): int => (int) $entry->net_amount + (int) $entry->tax_amount);

            return [
                'id' => $transaction->id,
                'date' => $transaction->date?->format('Y-m-d') ?? '',
                'fiscal_year' => $transaction->fiscalYear?->year,
                'description' => (string) ($transaction->description ?? ''),
                'debit' => $this->summarizeSubAccounts($debitEntries),
                'credit' => $this->summarizeSubAccounts($creditEntries),
                'amount' => $amount,
            ];
        })->values();
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     */
    private function summarizeSubAccounts($entries): string
    {
        return $entries
            ->map(fn (JournalEntry $entry): string => $entry->subAccount?->displayName() ?? '')
            ->filter(fn (string $label): bool => $label !== '')
            ->unique()
            ->values()
            ->implode(' / ');
    }

    /**
     * @return Collection<int, array{value: string, label: string}>
     */
    private function qualificationStatusOptions(): Collection
    {
        return collect(Counterparty::QUALIFICATION_STATUSES)
            ->map(fn (string $status): array => [
                'value' => $status,
                'label' => __('counterparties.qualification_status.'.$status),
            ])
            ->values();
    }

    /**
     * `form.registration_number` / `editForm.registration_number` を正規化する。
     * 正規化に失敗した場合は false を返し、当該フィールドへエラーを積む。
     */
    private function normalizeRegistrationNumberField(string $field): bool
    {
        [$container, $key] = explode('.', $field, 2);
        $raw = trim((string) ($this->{$container}[$key] ?? ''));

        if ($raw === '') {
            $this->{$container}[$key] = '';

            return true;
        }

        $normalized = Counterparty::normalizeRegistrationNumber($raw);

        if ($normalized === null) {
            $this->{$container}[$key] = $raw;
            $this->addError($field, __('counterparties.validation.registration_number_invalid'));

            return false;
        }

        $this->{$container}[$key] = $normalized;

        return true;
    }

    private function findCounterparty(int $counterpartyId): Counterparty
    {
        $unit = $this->currentUser()->selectedBusinessUnitOrFail();

        return $unit->counterparties()->findOrFail($counterpartyId);
    }

    private function currentUser(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('Counterparties\Manage は認証済みユーザーからのみ利用できます。');
        }

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function translatedAttributes(string $prefix = 'form'): array
    {
        return [
            $prefix.'.name' => __('counterparties.fields.name'),
            $prefix.'.registration_number' => __('counterparties.fields.registration_number'),
            $prefix.'.qualification_status' => __('counterparties.fields.qualification_status'),
            $prefix.'.notes' => __('counterparties.fields.notes'),
        ];
    }
}
