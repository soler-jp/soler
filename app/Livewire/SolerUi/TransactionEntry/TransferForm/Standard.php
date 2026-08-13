<?php

namespace App\Livewire\SolerUi\TransactionEntry\TransferForm;

use App\Livewire\SolerUi\TransactionEntry\Concerns\FormatsJapaneseAmount;
use App\Livewire\SolerUi\TransactionEntry\Concerns\ResolvesTransferOptions;
use App\Models\JournalEntry;
use App\Services\TransactionRegistrar;
use App\Support\TransactionEntryOptionFormatter;
use Illuminate\Support\Collection;
use Livewire\Component;

class Standard extends Component
{
    use FormatsJapaneseAmount;
    use ResolvesTransferOptions;

    private const MAX_AMOUNT = 10000000;

    public string $date_input = '';

    public $amount = null;

    public string $note = '';

    public ?int $from_sub_account_id = null;

    public ?int $to_sub_account_id = null;

    public int $fiscalYearYear = 0;

    /**
     * @var Collection<int, array{sub_account_id:int,label:string,display_name:string}>
     */
    public Collection $fromOptions;

    /**
     * @var Collection<int, array{sub_account_id:int,label:string,display_name:string}>
     */
    public Collection $toOptions;

    public function mount(): void
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;

        $this->fiscalYearYear = (int) $fiscalYear->year;
        $this->date_input = now()->format('md');
        $this->loadFormChoices();
    }

    public function submit(): void
    {
        $user = auth()->user();
        $unit = $user->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;

        $this->validate([
            'date_input' => ['required', 'string', 'regex:/^\d{3,4}$/'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'from_sub_account_id' => ['required', $unit->subAccountExistsRule()],
            'to_sub_account_id' => ['required', $unit->subAccountExistsRule()],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        [$month, $day] = $this->parseDateInput($this->date_input);

        if (! checkdate($month, $day, $this->fiscalYearYear)) {
            $this->addError('date_input', __('transactions.transfer_form.errors.invalid_date'));

            return;
        }

        if (! $this->isAllowedSubAccountId($this->fromOptions, $this->from_sub_account_id)) {
            $this->addError('from_sub_account_id', __('transactions.transfer_form.errors.invalid_transfer_account'));

            return;
        }

        if (! $this->isAllowedSubAccountId($this->toOptions, $this->to_sub_account_id)) {
            $this->addError('to_sub_account_id', __('transactions.transfer_form.errors.invalid_transfer_account'));

            return;
        }

        if ($this->from_sub_account_id === $this->to_sub_account_id) {
            $message = __('transactions.transfer_form.errors.same_account');
            $this->addError('from_sub_account_id', $message);
            $this->addError('to_sub_account_id', $message);

            return;
        }

        $date = sprintf('%04d-%02d-%02d', $this->fiscalYearYear, $month, $day);

        try {
            app(TransactionRegistrar::class)->register(
                $fiscalYear,
                [
                    'date' => $date,
                    'description' => $this->resolveDescription(),
                ],
                [
                    [
                        'sub_account_id' => $this->to_sub_account_id,
                        'type' => JournalEntry::TYPE_DEBIT,
                        'gross_amount' => (int) $this->amount,
                        'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                    ],
                    [
                        'sub_account_id' => $this->from_sub_account_id,
                        'type' => JournalEntry::TYPE_CREDIT,
                        'gross_amount' => (int) $this->amount,
                        'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                    ],
                ],
                $user,
            );

            $this->dispatch('dashboard-transaction-created');
            $this->reset([
                'amount',
                'note',
                'from_sub_account_id',
                'to_sub_account_id',
            ]);
            session()->flash('message', __('transactions.transfer_form.messages.registered'));
        } catch (\Exception $e) {
            session()->flash('error', __('transactions.transfer_form.errors.registration_failed').': '.$e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.soler-ui.transaction-entry.transfer-form.standard');
    }

    public function amountDisplay(): string
    {
        return $this->formatJapaneseAmount($this->amount);
    }

    public function amountSubmitLabel(): string
    {
        if ($this->amountInputInvalid()) {
            return __('transactions.shared.invalid_amount_submit');
        }

        $display = $this->amountDisplay();

        if ($display !== '') {
            return $display.' '.__('transactions.shared.submit_suffix');
        }

        return __('transactions.transfer_form.actions.submit');
    }

    public function amountInputInvalid(): bool
    {
        return $this->hasInvalidAmountInput($this->amount, max: self::MAX_AMOUNT);
    }

    /**
     * @return array{0:int,1:int}
     */
    protected function parseDateInput(string $input): array
    {
        $normalized = str_pad(trim($input), 4, '0', STR_PAD_LEFT);
        $month = (int) substr($normalized, 0, 2);
        $day = (int) substr($normalized, 2, 2);

        return [$month, $day];
    }

    protected function resolveDescription(): string
    {
        $note = trim($this->note);

        if ($note !== '') {
            return $note;
        }

        $fromName = $this->findOptionDisplayName($this->fromOptions, $this->from_sub_account_id) ?? '移動元';
        $toName = $this->findOptionDisplayName($this->toOptions, $this->to_sub_account_id) ?? '移動先';

        return $fromName.' → '.$toName.' 振替';
    }

    protected function loadFormChoices(): void
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $transferGroups = $unit->transferSubAccountGroups();
        $formatter = app(TransactionEntryOptionFormatter::class);

        $this->fromOptions = $formatter->transferFromOptions($transferGroups['from']);
        $this->toOptions = $formatter->transferToOptions($transferGroups['to']);
    }
}
