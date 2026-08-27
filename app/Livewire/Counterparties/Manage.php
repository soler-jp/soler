<?php

namespace App\Livewire\Counterparties;

use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use LogicException;

class Manage extends Component
{
    public ?int $editingId = null;

    public array $editForm = [
        'name' => '',
        'registration_number' => '',
        'qualification_history' => [],
        'notes' => '',
    ];

    /**
     * @var list<int>
     */
    public array $viewingTransactionsIds = [];

    public ?string $noticeMessage = null;

    public function edit(int $counterpartyId): void
    {
        $counterparty = $this->findCounterparty($counterpartyId);

        $this->editingId = $counterparty->id;
        $this->editForm = [
            'name' => $counterparty->name,
            'registration_number' => (string) ($counterparty->registration_number ?? ''),
            'qualification_history' => $this->qualificationHistoryInputs($counterparty),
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

    public function addQualificationHistoryRow(): void
    {
        $this->editForm['qualification_history'][] = $this->defaultQualificationHistoryRow();
    }

    public function removeQualificationHistoryRow(int $index): void
    {
        unset($this->editForm['qualification_history'][$index]);
        $this->editForm['qualification_history'] = array_values($this->editForm['qualification_history']);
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
        $this->editForm['qualification_history'] = $this->normalizeQualificationHistoryInputs($this->editForm['qualification_history'] ?? []);

        if (! $this->normalizeRegistrationNumberField('editForm.registration_number')) {
            return;
        }

        $counterpartyId = $counterparty->id;
        $historyWasConfirmed = $counterparty->qualification_status !== Counterparty::QUALIFICATION_STATUS_UNKNOWN;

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
            'editForm.qualification_history' => [$historyWasConfirmed ? 'required' : 'nullable', 'array'],
            'editForm.qualification_history.*.qualification_status' => ['required', 'in:'.implode(',', Counterparty::MUTABLE_QUALIFICATION_STATUSES)],
            'editForm.qualification_history.*.effective_from' => ['required', 'date_format:Y-m-d'],
            'editForm.notes' => ['nullable', 'string'],
        ], attributes: $this->translatedAttributes(prefix: 'editForm'))['editForm'];

        $historyInputs = array_values($validated['qualification_history'] ?? []);

        try {
            $history = $this->validatedQualificationHistory($historyInputs, $historyWasConfirmed);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        }

        $counterparty->fill([
            'name' => $validated['name'],
            'registration_number' => $validated['registration_number'] ?: null,
            'notes' => $validated['notes'] ?: null,
        ]);
        $counterparty->save();

        if ($history !== []) {
            $counterparty->replaceQualificationHistory($history, $actor);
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
            ->with([
                'qualificationEvents' => fn ($query) => $query
                    ->where('qualification_status', '!=', Counterparty::QUALIFICATION_STATUS_UNKNOWN)
                    ->orderBy('effective_from')
                    ->orderBy('recorded_at')
                    ->orderBy('id'),
            ])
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
        return collect(Counterparty::MUTABLE_QUALIFICATION_STATUSES)
            ->map(fn (string $status): array => [
                'value' => $status,
                'label' => __('counterparties.qualification_status.'.$status),
            ])
            ->values();
    }

    /**
     * `editForm.registration_number` を正規化する。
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
            $prefix.'.qualification_history' => __('counterparties.fields.qualification_history'),
            $prefix.'.qualification_history.*.qualification_status' => __('counterparties.fields.qualification_status'),
            $prefix.'.qualification_history.*.effective_from' => __('counterparties.fields.period_start'),
            $prefix.'.notes' => __('counterparties.fields.notes'),
        ];
    }

    /**
     * @return list<array{qualification_status: string, effective_from: string}>
     */
    private function qualificationHistoryInputs(Counterparty $counterparty): array
    {
        $history = $counterparty->qualificationEvents
            ->reject(fn ($event): bool => $event->qualification_status === Counterparty::QUALIFICATION_STATUS_UNKNOWN)
            ->map(fn ($event): array => [
                'qualification_status' => $event->qualification_status,
                'effective_from' => $event->effective_from->toDateString(),
            ])
            ->values()
            ->all();

        if ($history !== []) {
            return $history;
        }

        if ($counterparty->qualification_status === Counterparty::QUALIFICATION_STATUS_UNKNOWN) {
            return [];
        }

        return [$this->defaultQualificationHistoryRow()];
    }

    /**
     * @return list<array{qualification_status: string, effective_from: string}>
     */
    private function normalizeQualificationHistoryInputs(mixed $history): array
    {
        if (! is_array($history)) {
            return [];
        }

        $normalized = [];

        foreach ($history as $row) {
            if (! is_array($row)) {
                continue;
            }

            $normalized[] = [
                'qualification_status' => (string) ($row['qualification_status'] ?? ''),
                'effective_from' => trim((string) ($row['effective_from'] ?? '')),
            ];
        }

        return array_values($normalized);
    }

    /**
     * @param  list<array{qualification_status: string, effective_from: string}>  $historyInputs
     * @return list<array{qualification_status: string, effective_from: Carbon}>
     */
    private function validatedQualificationHistory(array $historyInputs, bool $historyWasConfirmed): array
    {
        if ($historyInputs === []) {
            if ($historyWasConfirmed) {
                throw ValidationException::withMessages([
                    'editForm.qualification_history' => __('counterparties.validation.qualification_history_required'),
                ]);
            }

            return [];
        }

        $history = collect($historyInputs)
            ->map(fn (array $row): array => [
                'qualification_status' => $row['qualification_status'],
                'effective_from' => Carbon::createFromFormat('Y-m-d', $row['effective_from'])->startOfDay(),
            ])
            ->sortBy(fn (array $row): int => $row['effective_from']->getTimestamp())
            ->values();

        $duplicatedDates = $history
            ->countBy(fn (array $row): string => $row['effective_from']->toDateString())
            ->filter(fn (int $count): bool => $count > 1);

        if ($duplicatedDates->isNotEmpty()) {
            throw ValidationException::withMessages([
                'editForm.qualification_history' => __('counterparties.validation.qualification_history_duplicate_dates'),
            ]);
        }

        foreach ($history->values() as $index => $row) {
            $previous = $history->get($index - 1);

            if ($previous !== null && $previous['qualification_status'] === $row['qualification_status']) {
                throw ValidationException::withMessages([
                    "editForm.qualification_history.$index.qualification_status" => __('counterparties.validation.qualification_history_consecutive_statuses'),
                ]);
            }
        }

        /** @var list<array{qualification_status: string, effective_from: Carbon}> $validatedHistory */
        $validatedHistory = $history->all();

        return $validatedHistory;
    }

    /**
     * @return array{qualification_status: string, effective_from: string}
     */
    private function defaultQualificationHistoryRow(): array
    {
        return [
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_QUALIFIED,
            'effective_from' => now()->toDateString(),
        ];
    }
}
