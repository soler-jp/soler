<?php

namespace App\Livewire\Pages;

use App\Models\CreditCard;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use App\Models\FiscalYear;
use App\Services\CreditCardImport\CreditCardCsvParserMismatchException;
use App\Services\CreditCardImport\CreditCardImportService;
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
        abort_unless($creditCard->business_unit_id === auth()->user()->selectedBusinessUnitOrFail()->id, 404);

        $this->creditCard = $creditCard;
        $this->activeStatementId = $this->statements()->first()?->id;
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
        if (! $this->creditCard->statements()->whereKey($statementId)->exists()) {
            return;
        }

        $this->activeStatementId = $statementId;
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
        $this->closeImportConfirmModal();
    }

    public function render(): View
    {
        $statements = $this->statements();
        $statementTabs = collect($this->fiscalYearMonths())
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
    private function fiscalYearMonths(): array
    {
        $businessUnit = auth()->user()->selectedBusinessUnitOrFail();
        $fiscalYear = $businessUnit->currentFiscalYear;

        if (! $fiscalYear instanceof FiscalYear || $fiscalYear->start_date === null || $fiscalYear->end_date === null) {
            return [];
        }

        $months = [];
        $cursor = CarbonImmutable::parse($fiscalYear->start_date)->startOfMonth();
        $end = CarbonImmutable::parse($fiscalYear->end_date)->startOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $months[] = $cursor;
            $cursor = $cursor->addMonth();
        }

        return $months;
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
            || $exception instanceof CreditCardCsvParserMismatchException) {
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
