<?php

namespace App\Livewire\Pages;

use App\Models\BusinessUnit;
use App\Models\CreditCard;
use App\Models\CreditCardStatement;
use App\Services\CreditCardImport\CreditCardCsvParserMismatchException;
use App\Services\CreditCardImport\CreditCardImportService;
use App\Services\CreditCardImport\CreditCardLastFourMismatchException;
use App\Services\CreditCardImport\UnsupportedCreditCardCsvFormatException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

class CreditCardIndex extends Component
{
    use WithFileUploads;

    public ?int $selectedCreditCardId = null;

    public ?TemporaryUploadedFile $uploadFile = null;

    public bool $showImportConfirmModal = false;

    public int $detailVersion = 0;

    public ?int $preferredStatementId = null;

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
    public array $importPreview = [
        'month_label' => null,
        'parser_label' => null,
        'line_count' => 0,
        'total_amount' => null,
        'is_reimport' => false,
        'replacement_line_count' => 0,
    ];

    public function render(): View
    {
        $businessUnit = $this->selectedBusinessUnit();
        $cards = $this->cards($businessUnit);

        if ($this->selectedCreditCardId === null || ! collect($cards)->contains(fn (array $card): bool => $card['id'] === $this->selectedCreditCardId)) {
            $this->selectedCreditCardId = $cards[0]['id'] ?? null;
        }

        return view('livewire.pages.credit-card-index', [
            'cards' => $cards,
            'selectedCreditCard' => $this->selectedCreditCard($businessUnit),
        ]);
    }

    public function updatedUploadFile(): void
    {
        if (! $this->uploadFile instanceof TemporaryUploadedFile) {
            return;
        }

        $this->openImportConfirm();
    }

    public function selectCreditCard(int $creditCardId): void
    {
        $businessUnit = $this->selectedBusinessUnit();

        if (! $businessUnit->creditCards()->where('is_active', true)->whereKey($creditCardId)->exists()) {
            return;
        }

        $this->selectedCreditCardId = $creditCardId;
        $this->preferredStatementId = null;
        $this->closeImportConfirmModal();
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
        $selectedCreditCard = $this->selectedCreditCard($this->selectedBusinessUnit());

        if (! $selectedCreditCard instanceof CreditCard || ! $this->uploadFile instanceof TemporaryUploadedFile) {
            throw ValidationException::withMessages([
                'uploadFile' => [__('credit_cards.show.errors.csv_missing')],
            ]);
        }

        $csvContents = $this->readUploadedCsv($this->uploadFile);
        $sourceFilename = $this->uploadFile->getClientOriginalName();

        try {
            $batch = app(CreditCardImportService::class)->import(
                $selectedCreditCard,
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

        if ($batch->statement instanceof CreditCardStatement) {
            $this->preferredStatementId = $batch->statement->id;
            $this->detailVersion++;
        }

        $this->closeImportConfirmModal();
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     name: string
     * }>
     */
    private function cards(BusinessUnit $businessUnit): array
    {
        return $businessUnit
            ->creditCards()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (CreditCard $creditCard): array => $this->buildCardRow($creditCard))
            ->all();
    }

    /**
     * @return array{
     *     id: int,
     *     name: string
     * }
     */
    private function buildCardRow(CreditCard $creditCard): array
    {
        return [
            'id' => $creditCard->id,
            'name' => $creditCard->name,
        ];
    }

    private function selectedBusinessUnit(): BusinessUnit
    {
        return auth()->user()->selectedBusinessUnitOrFail();
    }

    private function selectedCreditCard(BusinessUnit $businessUnit): ?CreditCard
    {
        if ($this->selectedCreditCardId === null) {
            return null;
        }

        return $businessUnit
            ->creditCards()
            ->where('is_active', true)
            ->find($this->selectedCreditCardId);
    }

    private function openImportConfirm(): void
    {
        $selectedCreditCard = $this->selectedCreditCard($this->selectedBusinessUnit());

        if (! $selectedCreditCard instanceof CreditCard) {
            $this->closeImportConfirmModal();

            return;
        }

        $this->resetValidation('uploadFile');

        $validated = $this->validate([
            'uploadFile' => ['required', File::types(['csv', 'txt'])->max(12 * 1024)],
        ]);

        /** @var TemporaryUploadedFile $uploadedFile */
        $uploadedFile = $validated['uploadFile'];
        $csvContents = $this->readUploadedCsv($uploadedFile);

        try {
            $preview = app(CreditCardImportService::class)->previewImport(
                $selectedCreditCard,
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
        $existingStatement = $selectedCreditCard->statements()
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
