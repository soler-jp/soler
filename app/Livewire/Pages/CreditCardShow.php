<?php

namespace App\Livewire\Pages;

use App\Models\CreditCard;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use App\Models\FiscalYear;
use App\Services\CreditCardImport\CreditCardCsvParserMismatchException;
use App\Services\CreditCardImport\CreditCardImportService;
use App\Services\CreditCardImport\CreditCardLastFourMismatchException;
use App\Services\CreditCardImport\UnsupportedCreditCardCsvFormatException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

class CreditCardShow extends Component
{
    use WithFileUploads;

    public CreditCard $creditCard;

    public ?string $activeYearKey = null;

    public ?int $activeStatementId = null;

    public ?TemporaryUploadedFile $uploadFile = null;

    public bool $showImportConfirmModal = false;

    /**
     * @var array{
     *     month_label: string|null,
     *     parser_label: string|null,
     *     line_count: int,
     *     total_amount: string|null,
     *     is_reimport: bool,
     *     replacement_line_count: int
     * }
     */
    public array $importPreview = [];

    public function mount(CreditCard $creditCard): void
    {
        $businessUnit = auth()->user()->selectedBusinessUnitOrFail();

        abort_unless($creditCard->business_unit_id === $businessUnit->id, 404);

        $this->creditCard = $creditCard;
        $statements = $this->statements();
        $latestStatement = $statements->first();

        $this->activeStatementId = $latestStatement?->id;
        $this->activeYearKey = $this->defaultYearKey($latestStatement);
        $this->syncActiveStatementForYear($statements);
        $this->importPreview = $this->emptyImportPreview();
    }

    public function updatedUploadFile(): void
    {
        if (! $this->uploadFile instanceof TemporaryUploadedFile) {
            return;
        }

        $this->openImportConfirm();
    }

    public function selectStatement(int $statementId): void
    {
        /** @var CreditCardStatement|null $statement */
        $statement = $this->creditCard->statements()->find($statementId);

        if (! $statement instanceof CreditCardStatement) {
            return;
        }

        $this->activeStatementId = $statement->id;
        $this->activeYearKey = $this->yearOptionForStatement($statement)['key'] ?? $this->activeYearKey;
    }

    public function selectYear(string $yearKey): void
    {
        if (! $this->yearOptions()->contains(fn (array $yearOption): bool => $yearOption['key'] === $yearKey)) {
            return;
        }

        $this->activeYearKey = $yearKey;
        $this->syncActiveStatementForYear();
    }

    public function selectPreviousYear(): void
    {
        $yearKeys = $this->yearOptions()->pluck('key')->values();
        $currentIndex = $yearKeys->search($this->activeYearKey);

        if (! is_int($currentIndex) || ! $yearKeys->has($currentIndex + 1)) {
            return;
        }

        $this->selectYear((string) $yearKeys[$currentIndex + 1]);
    }

    public function selectNextYear(): void
    {
        $yearKeys = $this->yearOptions()->pluck('key')->values();
        $currentIndex = $yearKeys->search($this->activeYearKey);

        if (! is_int($currentIndex) || $currentIndex === 0) {
            return;
        }

        $this->selectYear((string) $yearKeys[$currentIndex - 1]);
    }

    public function closeImportConfirmModal(): void
    {
        $this->showImportConfirmModal = false;
        $this->uploadFile = null;
        $this->importPreview = $this->emptyImportPreview();
        $this->resetErrorBag('uploadFile');
    }

    public function confirmImport(): void
    {
        if (! $this->uploadFile instanceof TemporaryUploadedFile) {
            throw ValidationException::withMessages([
                'uploadFile' => ['取り込み対象のCSVが見つかりません。もう一度ファイルを選択してください。'],
            ]);
        }

        $csvContents = $this->readUploadedCsv($this->uploadFile);
        $sourceFilename = $this->uploadFile->getClientOriginalName();

        try {
            $batch = app(CreditCardImportService::class)->import(
                $this->creditCard,
                $csvContents,
                $sourceFilename,
                auth()->user(),
            );
        } catch (InvalidArgumentException $exception) {
            $this->showImportConfirmModal = false;
            $this->uploadFile = null;
            $this->importPreview = $this->emptyImportPreview();
            $this->addError('uploadFile', $this->confirmImportErrorMessage($exception));

            return;
        }

        $this->activeStatementId = $batch->statement?->id;
        $this->activeYearKey = $batch->statement instanceof CreditCardStatement
            ? ($this->yearOptionForStatement($batch->statement)['key'] ?? $this->activeYearKey)
            : $this->activeYearKey;
        $this->closeImportConfirmModal();
    }

    public function render(): View
    {
        $statements = $this->statements();
        $yearOptions = $this->yearOptions();
        $yearKeys = $yearOptions->pluck('key')->values();
        $activeYear = $yearOptions->firstWhere('key', $this->activeYearKey);
        $activeYearIndex = is_array($activeYear)
            ? $yearKeys->search($activeYear['key'])
            : false;
        $statementTabs = collect($this->yearMonths($activeYear))
            ->map(function (CarbonImmutable $month) use ($statements): array {
                $statement = $statements->first(fn (CreditCardStatement $candidate): bool => $candidate->statement_year === (int) $month->format('Y')
                    && $candidate->statement_month === (int) $month->format('n'));

                return [
                    'id' => $statement?->id,
                    'label' => $month->isoFormat('M月'),
                    'is_available' => $statement instanceof CreditCardStatement,
                    'line_count' => $statement instanceof CreditCardStatement ? $this->activeLineCount($statement) : 0,
                ];
            });
        $activeStatement = $statements->firstWhere('id', $this->activeStatementId);
        $activeStatementTab = collect($statementTabs)->firstWhere('id', $this->activeStatementId);

        return view('livewire.pages.credit-card-show', [
            'activeYearLabel' => $activeYear['label'] ?? null,
            'hasAnyStatements' => $statements->isNotEmpty(),
            'hasPreviousYear' => is_int($activeYearIndex) && $yearKeys->has($activeYearIndex + 1),
            'hasNextYear' => is_int($activeYearIndex) && $activeYearIndex > 0,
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

    private function openImportConfirm(): void
    {
        $this->resetValidation('uploadFile');

        $validated = $this->validate([
            'uploadFile' => ['required', File::types(['csv', 'txt'])->max(12 * 1024)],
        ]);

        /** @var TemporaryUploadedFile $uploadedFile */
        $uploadedFile = $validated['uploadFile'];
        $csvContents = $this->readUploadedCsv($uploadedFile);
        try {
            $preview = app(CreditCardImportService::class)->previewImport(
                $this->creditCard,
                $csvContents,
                auth()->user(),
            );
        } catch (InvalidArgumentException $exception) {
            $this->showImportConfirmModal = false;
            $this->uploadFile = null;
            $this->importPreview = $this->emptyImportPreview();
            $this->addError('uploadFile', $this->importErrorMessage($exception));

            return;
        }

        $parsedStatement = $preview['statement'];
        $existingStatement = $this->creditCard->statements()
            ->where('statement_year', $parsedStatement->statementYear)
            ->where('statement_month', $parsedStatement->statementMonth)
            ->withCount('activeLines')
            ->first();

        $this->importPreview = [
            'month_label' => sprintf('%d年%d月', $parsedStatement->statementYear, $parsedStatement->statementMonth),
            'parser_label' => __('credit_cards.parser_labels.'.$preview['parser']->key()),
            'line_count' => $parsedStatement->lineCount(),
            'total_amount' => $parsedStatement->totalAmount !== null ? number_format($parsedStatement->totalAmount).'円' : null,
            'is_reimport' => $existingStatement instanceof CreditCardStatement,
            'replacement_line_count' => $existingStatement instanceof CreditCardStatement
                ? $existingStatement->active_lines_count
                : 0,
        ];
        $this->showImportConfirmModal = true;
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

    /**
     * @return array<int, CarbonImmutable>
     */
    private function yearMonths(?array $activeYear): array
    {
        if (! is_array($activeYear)) {
            return [];
        }

        $months = [];
        $cursor = CarbonImmutable::parse($activeYear['start_date'])->startOfMonth();
        $end = CarbonImmutable::parse($activeYear['end_date'])->startOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $months[] = $cursor;
            $cursor = $cursor->addMonth();
        }

        return $months;
    }

    /**
     * @return Collection<int, FiscalYear>
     */
    private function fiscalYears(): Collection
    {
        return auth()->user()->selectedBusinessUnitOrFail()
            ->fiscalYears()
            ->orderByDesc('year')
            ->get();
    }

    /**
     * @return Collection<int, array{key: string, label: string, start_date: string, end_date: string, sort_year: int}>
     */
    private function yearOptions(): Collection
    {
        $fiscalYearOptions = $this->fiscalYears()
            ->filter(fn (FiscalYear $fiscalYear): bool => $fiscalYear->start_date !== null && $fiscalYear->end_date !== null)
            ->map(fn (FiscalYear $fiscalYear): array => [
                'key' => 'fiscal-year:'.$fiscalYear->id,
                'label' => $fiscalYear->year.'年度',
                'start_date' => (string) $fiscalYear->start_date,
                'end_date' => (string) $fiscalYear->end_date,
                'sort_year' => $fiscalYear->year,
            ]);

        $coveredStatementYears = $fiscalYearOptions
            ->flatMap(function (array $yearOption): array {
                $years = [];
                $cursor = CarbonImmutable::parse($yearOption['start_date'])->startOfMonth();
                $end = CarbonImmutable::parse($yearOption['end_date'])->startOfMonth();

                while ($cursor->lessThanOrEqualTo($end)) {
                    $years[] = (int) $cursor->format('Y');
                    $cursor = $cursor->addMonth();
                }

                return array_values(array_unique($years));
            })
            ->unique()
            ->values();

        $statementYearOptions = $this->statements()
            ->pluck('statement_year')
            ->unique()
            ->filter(fn (int $statementYear): bool => ! $coveredStatementYears->contains($statementYear))
            ->map(fn (int $statementYear): array => [
                'key' => 'statement-year:'.$statementYear,
                'label' => $statementYear.'年',
                'start_date' => CarbonImmutable::create($statementYear, 1, 1)->toDateString(),
                'end_date' => CarbonImmutable::create($statementYear, 12, 1)->endOfMonth()->toDateString(),
                'sort_year' => $statementYear,
            ]);

        return $fiscalYearOptions
            ->concat($statementYearOptions)
            ->sortByDesc('sort_year')
            ->values();
    }

    private function defaultYearKey(?CreditCardStatement $statement): ?string
    {
        $currentFiscalYear = auth()->user()->selectedBusinessUnitOrFail()->currentFiscalYear;

        return $this->yearOptionForStatement($statement)['key']
            ?? ($currentFiscalYear instanceof FiscalYear ? 'fiscal-year:'.$currentFiscalYear->id : null)
            ?? $this->yearOptions()->first()['key']
            ?? null;
    }

    private function syncActiveStatementForYear(?Collection $statements = null): void
    {
        $statements ??= $this->statements();
        $activeYear = $this->yearOptions()->firstWhere('key', $this->activeYearKey);

        if (! is_array($activeYear)) {
            $this->activeStatementId = $statements->first()?->id;

            return;
        }

        $activeStatement = $statements->firstWhere('id', $this->activeStatementId);

        if ($activeStatement instanceof CreditCardStatement && $this->statementBelongsToYearOption($activeStatement, $activeYear)) {
            return;
        }

        $this->activeStatementId = $statements
            ->first(fn (CreditCardStatement $statement): bool => $this->statementBelongsToYearOption($statement, $activeYear))
            ?->id;
    }

    /**
     * @return array{key: string, label: string, start_date: string, end_date: string, sort_year: int}|null
     */
    private function yearOptionForStatement(?CreditCardStatement $statement): ?array
    {
        if (! $statement instanceof CreditCardStatement) {
            return null;
        }

        return $this->yearOptions()
            ->first(fn (array $yearOption): bool => $this->statementBelongsToYearOption($statement, $yearOption));
    }

    /**
     * @param  array{key: string, label: string, start_date: string, end_date: string, sort_year: int}  $yearOption
     */
    private function statementBelongsToYearOption(CreditCardStatement $statement, array $yearOption): bool
    {
        $statementMonth = CarbonImmutable::create($statement->statement_year, $statement->statement_month, 1)->startOfDay();
        $start = CarbonImmutable::parse($yearOption['start_date'])->startOfDay();
        $end = CarbonImmutable::parse($yearOption['end_date'])->endOfDay();

        return $statementMonth->betweenIncluded($start, $end);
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

    /**
     * @return array{
     *     month_label: string|null,
     *     parser_label: string|null,
     *     line_count: int,
     *     total_amount: string|null,
     *     is_reimport: bool,
     *     replacement_line_count: int
     * }
     */
    private function emptyImportPreview(): array
    {
        return [
            'month_label' => null,
            'parser_label' => null,
            'line_count' => 0,
            'total_amount' => null,
            'is_reimport' => false,
            'replacement_line_count' => 0,
        ];
    }

    /**
     * 確定（書き込み）時のエラー文言を決める。プレビュー段階でパース・形式は検証済みなので、
     * ここに到達する既知でない InvalidArgumentException は決算済み年度の取引を含む月の
     * 再取り込みブロックとみなす。
     */
    private function confirmImportErrorMessage(InvalidArgumentException $exception): string
    {
        if ($exception instanceof UnsupportedCreditCardCsvFormatException
            || $exception instanceof CreditCardCsvParserMismatchException
            || $exception instanceof CreditCardLastFourMismatchException) {
            return $this->importErrorMessage($exception);
        }

        return __('credit_cards.show.errors.reimport_blocked');
    }

    private function importErrorMessage(InvalidArgumentException $exception): string
    {
        if ($exception instanceof UnsupportedCreditCardCsvFormatException) {
            return __('credit_cards.show.errors.unsupported_csv');
        }

        if ($exception instanceof CreditCardCsvParserMismatchException) {
            return __('credit_cards.show.errors.parser_mismatch');
        }

        if ($exception instanceof CreditCardLastFourMismatchException) {
            return __('credit_cards.show.errors.last_four_mismatch');
        }

        return __('credit_cards.show.errors.unknown_import_error');
    }

    private function readUploadedCsv(TemporaryUploadedFile $uploadedFile): string
    {
        try {
            return $uploadedFile->get();
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'uploadFile' => [__('credit_cards.show.errors.upload_read_failed')],
            ]);
        }
    }
}
