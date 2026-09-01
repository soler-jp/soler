<?php

namespace App\Livewire\SolerUi\TransactionEntry\RevenueForm;

use App\Livewire\SolerUi\TransactionEntry\Concerns\FormatsJapaneseAmount;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Services\TransactionRegistrar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;

class Weekly extends Component
{
    use FormatsJapaneseAmount;

    private const MAX_AMOUNT = 10000000;

    /**
     * @var array<int, string>
     */
    private const WEEKDAY_LABELS = ['日', '月', '火', '水', '木', '金', '土'];

    public string $week_start_date = '';

    public string $default_note = '';

    public ?int $default_receipt_sub_account_id = null;

    public ?int $revenue_sub_account_id = null;

    public int $fiscalYearYear = 0;

    /**
     * @var list<array{id:int,label:string}>
     */
    public array $receipt_options = [];

    /**
     * @var list<array{date:string,entries:list<array{uuid:string,receipt_sub_account_id:?int,amount_8:mixed,amount_10:mixed,note:string}>}>
     */
    public array $days = [];

    /**
     * @var array<string, list<array{id:int,description:string,receipt_label:string,amount_8:int,amount_10:int,total:int}>>|null
     */
    private ?array $registeredEntriesCache = null;

    public function mount(): void
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;

        $this->fiscalYearYear = (int) $fiscalYear->year;
        $this->week_start_date = $this->defaultWeekStartDate($this->fiscalYearYear)->toDateString();
        $this->revenue_sub_account_id = $unit->defaultRevenueSubAccount()?->id;
        $this->receipt_options = $this->buildReceiptOptions();
        $this->default_receipt_sub_account_id = $this->receipt_options[0]['id'] ?? null;

        $this->rebuildDays();
    }

    public function previousWeek(): void
    {
        $this->moveWeekBy(-7);
    }

    public function nextWeek(): void
    {
        $this->moveWeekBy(7);
    }

    public function updatedWeekStartDate(): void
    {
        if (! $this->weekRangeFitsFiscalYear($this->week_start_date)) {
            $this->addError('week_start_date', __('transactions.weekly_revenue_form.errors.week_out_of_fiscal_year'));

            return;
        }

        $this->resetErrorBag('week_start_date');
        $this->rebuildDays();
    }

    public function updatedDefaultReceiptSubAccountId(): void
    {
        foreach ($this->days as $dayIndex => $day) {
            foreach ($day['entries'] as $entryIndex => $entry) {
                if ($this->entryTotal($entry) === 0 && trim((string) ($entry['note'] ?? '')) === '') {
                    $this->days[$dayIndex]['entries'][$entryIndex]['receipt_sub_account_id'] = $this->default_receipt_sub_account_id;
                }
            }
        }
    }

    public function addEntry(int $dayIndex): void
    {
        $this->days[$dayIndex]['entries'][] = $this->makeEntry();
    }

    public function removeEntry(int $dayIndex, int $entryIndex): void
    {
        $entries = $this->days[$dayIndex]['entries'] ?? [];

        if (count($entries) <= 1) {
            $this->days[$dayIndex]['entries'][0] = $this->makeEntry();

            return;
        }

        unset($this->days[$dayIndex]['entries'][$entryIndex]);
        $this->days[$dayIndex]['entries'] = array_values($this->days[$dayIndex]['entries']);
    }

    public function submit(): void
    {
        if (! $this->runValidation()) {
            return;
        }

        $user = auth()->user();
        $unit = $user->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;
        $registrar = app(TransactionRegistrar::class);

        $registeredCount = 0;
        $registeredTotal = 0;

        try {
            DB::transaction(function () use ($registrar, $fiscalYear, $user, &$registeredCount, &$registeredTotal): void {
                foreach ($this->days as $day) {
                    foreach ($day['entries'] as $entry) {
                        $grossEight = $this->normalizeAmount($entry['amount_8'] ?? null);
                        $grossTen = $this->normalizeAmount($entry['amount_10'] ?? null);

                        if ($grossEight === 0 && $grossTen === 0) {
                            continue;
                        }

                        $grossAmount = $grossEight + $grossTen;
                        $description = $this->resolveDescription($entry);
                        $receiptSubAccountId = (int) ($entry['receipt_sub_account_id'] ?: $this->default_receipt_sub_account_id);

                        $journalEntries = [
                            [
                                'sub_account_id' => $receiptSubAccountId,
                                'type' => JournalEntry::TYPE_DEBIT,
                                'gross_amount' => $grossAmount,
                                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                            ],
                        ];

                        if ($grossEight > 0) {
                            $journalEntries[] = [
                                'sub_account_id' => $this->revenue_sub_account_id,
                                'type' => JournalEntry::TYPE_CREDIT,
                                'gross_amount' => $grossEight,
                                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
                            ];
                        }

                        if ($grossTen > 0) {
                            $journalEntries[] = [
                                'sub_account_id' => $this->revenue_sub_account_id,
                                'type' => JournalEntry::TYPE_CREDIT,
                                'gross_amount' => $grossTen,
                                'tax_type' => $this->mapTenPercentTaxType($fiscalYear),
                            ];
                        }

                        $registrar->register($fiscalYear, [
                            'date' => $day['date'],
                            'description' => $description,
                        ], $journalEntries, $user);

                        $registeredCount++;
                        $registeredTotal += $grossAmount;
                    }
                }
            });

            $this->dispatch('dashboard-transaction-created');
            $this->rebuildDays();

            session()->flash('weekly_revenue_message', __('transactions.weekly_revenue_form.messages.registered', [
                'count' => number_format($registeredCount),
                'amount' => number_format($registeredTotal),
            ]));
        } catch (\Throwable $e) {
            session()->flash('weekly_revenue_error', __('transactions.weekly_revenue_form.errors.registration_failed').': '.$e->getMessage());
        }
    }

    public function dayLabel(int $dayIndex): string
    {
        $date = Carbon::parse($this->days[$dayIndex]['date']);

        return sprintf(
            '%d/%d(%s)',
            $date->month,
            $date->day,
            self::WEEKDAY_LABELS[$date->dayOfWeek],
        );
    }

    public function dayTotal(int $dayIndex): int
    {
        return collect($this->days[$dayIndex]['entries'] ?? [])
            ->sum(fn (array $entry): int => $this->entryTotal($entry));
    }

    public function weekTotal(): int
    {
        return collect($this->days)->sum(
            fn (array $day): int => collect($day['entries'])->sum(fn (array $entry): int => $this->entryTotal($entry))
        );
    }

    /**
     * @return array<string, list<array{id:int,description:string,receipt_label:string,amount_8:int,amount_10:int,total:int}>>
     */
    public function registeredEntriesByDate(): array
    {
        if ($this->registeredEntriesCache !== null) {
            return $this->registeredEntriesCache;
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->week_start_date)) {
            return $this->registeredEntriesCache = [];
        }

        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;

        $start = Carbon::parse($this->week_start_date);
        $end = $start->copy()->addDays(6);

        $salesTaxTypes = [
            JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
            JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10,
        ];

        $transactions = Transaction::query()
            ->with(['journalEntries.subAccount.account'])
            ->whereBelongsTo($fiscalYear)
            ->where('is_active', true)
            ->where('is_planned', false)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereHas('journalEntries', fn ($query) => $query
                ->where('type', JournalEntry::TYPE_CREDIT)
                ->whereIn('tax_type', $salesTaxTypes))
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        return $this->registeredEntriesCache = $transactions
            ->groupBy(fn (Transaction $t): string => $t->date->toDateString())
            ->map(fn ($group): array => $group
                ->map(fn (Transaction $t): array => $this->summarizeRegisteredTransaction($t))
                ->values()
                ->all())
            ->all();
    }

    /**
     * @return list<array{id:int,description:string,receipt_label:string,amount_8:int,amount_10:int,total:int}>
     */
    public function registeredEntriesForDay(int $dayIndex): array
    {
        $date = $this->days[$dayIndex]['date'] ?? null;

        if ($date === null) {
            return [];
        }

        return $this->registeredEntriesByDate()[$date] ?? [];
    }

    public function registeredDayTotal(int $dayIndex): int
    {
        return collect($this->registeredEntriesForDay($dayIndex))
            ->sum(fn (array $entry): int => (int) $entry['total']);
    }

    public function registeredWeekTotal(): int
    {
        return collect($this->registeredEntriesByDate())
            ->flatten(1)
            ->sum(fn (array $entry): int => (int) $entry['total']);
    }

    public function entryTotalAmount(int $dayIndex, int $entryIndex): int
    {
        return $this->entryTotal($this->days[$dayIndex]['entries'][$entryIndex] ?? []);
    }

    public function render()
    {
        return view('livewire.soler-ui.transaction-entry.revenue-form.weekly');
    }

    protected function runValidation(): bool
    {
        if (empty($this->revenue_sub_account_id)) {
            $this->addError('days', __('transactions.weekly_revenue_form.errors.revenue_account_missing'));

            return false;
        }

        $user = auth()->user();
        $unit = $user->selectedBusinessUnitOrFail();

        $this->validate([
            'week_start_date' => ['required', 'date'],
            'default_note' => ['nullable', 'string', 'max:255'],
            'default_receipt_sub_account_id' => ['required', $unit->subAccountExistsRule()],
            'days' => ['required', 'array', 'size:7'],
            'days.*' => ['array:date,entries'],
            'days.*.date' => ['required', 'date'],
            'days.*.entries' => ['required', 'array', 'list'],
            'days.*.entries.*' => ['array:uuid,receipt_sub_account_id,amount_8,amount_10,note'],
            'days.*.entries.*.receipt_sub_account_id' => ['nullable', $unit->subAccountExistsRule()],
            'days.*.entries.*.amount_8' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'days.*.entries.*.amount_10' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'days.*.entries.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $this->weekRangeFitsFiscalYear($this->week_start_date)) {
            $this->addError('week_start_date', __('transactions.weekly_revenue_form.errors.week_out_of_fiscal_year'));

            return false;
        }

        $hasAtLeastOneEntry = collect($this->days)
            ->flatMap(fn (array $day): array => $day['entries'])
            ->contains(fn (array $entry): bool => $this->entryTotal($entry) > 0);

        if (! $hasAtLeastOneEntry) {
            $this->addError('days', __('transactions.weekly_revenue_form.errors.empty_week'));

            return false;
        }

        return true;
    }

    protected function rebuildDays(): void
    {
        $start = Carbon::parse($this->week_start_date);

        $this->days = collect(range(0, 6))
            ->map(function (int $offset) use ($start): array {
                return [
                    'date' => $start->copy()->addDays($offset)->toDateString(),
                    'entries' => [$this->makeEntry()],
                ];
            })
            ->all();

        $this->registeredEntriesCache = null;
    }

    /**
     * @return array{uuid:string,receipt_sub_account_id:?int,amount_8:mixed,amount_10:mixed,note:string}
     */
    protected function makeEntry(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'receipt_sub_account_id' => $this->default_receipt_sub_account_id,
            'amount_8' => null,
            'amount_10' => null,
            'note' => '',
        ];
    }

    /**
     * @return list<array{id:int,label:string}>
     */
    protected function buildReceiptOptions(): array
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $groups = $unit->transactionEntryReceiptSubAccountGroups();

        return collect($groups['standard'])
            ->concat($groups['owner_draw'])
            ->concat($groups['special'])
            ->map(fn ($subAccount): array => [
                'id' => $subAccount->id,
                'label' => $subAccount->displayName(),
            ])
            ->unique('id')
            ->values()
            ->all();
    }

    protected function moveWeekBy(int $days): void
    {
        $candidate = Carbon::parse($this->week_start_date)->addDays($days);

        if (! $this->weekRangeFitsFiscalYear($candidate->toDateString())) {
            return;
        }

        $this->week_start_date = $candidate->toDateString();
        $this->resetErrorBag('week_start_date');
        $this->rebuildDays();
    }

    protected function weekRangeFitsFiscalYear(string $date): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        $start = Carbon::parse($date);
        $end = $start->copy()->addDays(6);

        return $start->year === $this->fiscalYearYear && $end->year === $this->fiscalYearYear;
    }

    protected function defaultWeekStartDate(int $year): Carbon
    {
        $current = now();
        $month = min($current->month, 12);
        $day = min($current->day, Carbon::createMidnightDate($year, $month, 1)->daysInMonth);

        $date = Carbon::createMidnightDate($year, $month, $day);

        if (! $this->weekRangeFitsFiscalYear($date->toDateString())) {
            return Carbon::createMidnightDate($year, 1, 1);
        }

        return $date;
    }

    protected function normalizeAmount(mixed $amount): int
    {
        return $this->parseAmountInput($amount) ?? 0;
    }

    protected function entryTotal(array $entry): int
    {
        return $this->normalizeAmount($entry['amount_8'] ?? null) + $this->normalizeAmount($entry['amount_10'] ?? null);
    }

    protected function resolveDescription(array $entry): string
    {
        $note = trim((string) ($entry['note'] ?? ''));

        if ($note !== '') {
            return $note;
        }

        $defaultNote = trim($this->default_note);

        if ($defaultNote !== '') {
            return $defaultNote;
        }

        return '売上';
    }

    protected function mapTenPercentTaxType(FiscalYear $fiscalYear): string
    {
        return $fiscalYear->is_taxable
            ? JournalEntry::TAX_TYPE_TAXABLE_SALES_10
            : JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10;
    }

    /**
     * @return array{id:int,description:string,receipt_label:string,amount_8:int,amount_10:int,total:int}
     */
    private function summarizeRegisteredTransaction(Transaction $transaction): array
    {
        $entries = $transaction->journalEntries;

        $amount8 = (int) $entries
            ->where('type', JournalEntry::TYPE_CREDIT)
            ->where('tax_type', JournalEntry::TAX_TYPE_TAXABLE_SALES_8)
            ->sum('gross_amount');

        $amount10 = (int) $entries
            ->where('type', JournalEntry::TYPE_CREDIT)
            ->whereIn('tax_type', [
                JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
                JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10,
            ])
            ->sum('gross_amount');

        $receiptEntry = $entries
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->firstWhere('tax_type', JournalEntry::TAX_TYPE_OUT_OF_SCOPE);

        $receiptEntry ??= $entries->firstWhere('type', JournalEntry::TYPE_DEBIT);

        return [
            'id' => (int) $transaction->id,
            'description' => (string) $transaction->description,
            'receipt_label' => $receiptEntry?->subAccount?->displayName() ?? '',
            'amount_8' => $amount8,
            'amount_10' => $amount10,
            'total' => $amount8 + $amount10,
        ];
    }
}
