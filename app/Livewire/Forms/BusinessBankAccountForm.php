<?php

namespace App\Livewire\Forms;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\Todo;
use App\Models\User;
use App\Services\BankAccountCreator;
use App\Services\OpeningBalanceUpdater;
use App\Services\TodoService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidationValidator;
use Livewire\Component;
use LogicException;

class BusinessBankAccountForm extends Component
{
    use AuthorizesBusinessUnitAccess;

    public ?Todo $todo = null;

    public ?BusinessUnit $businessUnit = null;

    public ?FiscalYear $fiscalYear = null;

    /**
     * @var array<string, mixed>
     */
    public array $inputs = [];

    public ?string $noticeMessage = null;

    public ?string $errorMessage = null;

    public function mount(?Todo $todo = null, ?BusinessUnit $businessUnit = null, ?FiscalYear $fiscalYear = null): void
    {
        $this->todo = $todo;
        $this->businessUnit = $businessUnit;
        $this->fiscalYear = $fiscalYear;

        if ($this->todo instanceof Todo) {
            $this->todo->loadMissing('businessUnit', 'fiscalYear');
            $this->businessUnit = $this->todo->businessUnit;
            $this->fiscalYear = $this->todo->fiscalYear;
        }

        if (! $this->businessUnit instanceof BusinessUnit) {
            throw new LogicException('BusinessBankAccountForm は事業体コンテキストが必要です。');
        }

        $this->authorizeBusinessUnitAccess(
            $this->businessUnit,
            $this->currentUser(),
            'この事業体の銀行口座を参照する権限がありません。'
        );

        $this->inputs = $this->defaultInputs();
    }

    public function addItem(string $field): void
    {
        if ($field !== 'bank_accounts') {
            return;
        }

        $items = $this->inputs[$field] ?? [];

        if (! is_array($items)) {
            $items = [];
        }

        $items[] = $this->defaultItemInputs();
        $this->inputs[$field] = array_values($items);
    }

    public function removeItem(string $field, int $index): void
    {
        $items = $this->inputs[$field] ?? null;

        if (! is_array($items) || ! array_key_exists($index, $items)) {
            return;
        }

        unset($items[$index]);
        $this->inputs[$field] = array_values($items);
    }

    public function submit(
        BankAccountCreator $bankAccountCreator,
        OpeningBalanceUpdater $openingBalanceUpdater,
        TodoService $todoService,
    ): mixed {
        $this->resetMessages();
        $this->resetErrorBag();

        try {
            $validatedInputs = $this->validateAndNormalizeInputs();
            $fiscalYear = $this->requireFiscalYear();

            DB::transaction(function () use (
                $bankAccountCreator,
                $openingBalanceUpdater,
                $todoService,
                $validatedInputs,
                $fiscalYear,
            ): void {
                $createdBankAccounts = array_map(
                    fn (array $bankAccount): array => [
                        'bank_account' => $bankAccountCreator->create(
                            $this->requireBusinessUnit(),
                            $bankAccount['label'],
                            null,
                            null,
                            $this->currentUser(),
                        ),
                        'opening_balance' => $bankAccount['opening_balance'],
                    ],
                    $validatedInputs['bank_accounts'],
                );

                $openingBalanceUpdater->update(
                    $fiscalYear,
                    $createdBankAccounts,
                    $this->currentUser(),
                );

                if ($this->todo instanceof Todo) {
                    $todoService->complete($this->todo, $this->currentUser());
                }
            });

            if ($this->todo instanceof Todo) {
                session()->flash('message', __('setup_todos.common.todo_completed_flash'));

                return $this->redirect(route('dashboard'));
            }

            $this->inputs = $this->defaultInputs();
            $this->noticeMessage = __('payment_locations.notices.saved', [
                'label' => __('payment_locations.sections.business_bank.short'),
            ]);
        } catch (ValidationException $exception) {
            $this->mapValidationErrors($exception);

            return null;
        } catch (AuthorizationException|DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return null;
        }

        return null;
    }

    public function complete(TodoService $todoService): mixed
    {
        if (! $this->todo instanceof Todo) {
            return null;
        }

        $todoService->complete($this->todo, $this->currentUser());
        session()->flash('message', __('setup_todos.common.todo_completed_flash'));

        return $this->redirect(route('dashboard'));
    }

    public function render(): View
    {
        return view('livewire.forms.business-bank-account-form', [
            'isTodoMode' => $this->todo instanceof Todo,
            'registeredNames' => $this->registeredBusinessBankNames(),
            'descriptionDate' => $this->fiscalYear?->start_date?->format('Y/n/j'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultInputs(): array
    {
        return [
            'bank_accounts' => [$this->defaultItemInputs()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultItemInputs(): array
    {
        return [
            'label' => '',
            'opening_balance' => null,
        ];
    }

    protected function currentUser(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('BusinessBankAccountForm は認証済みユーザーからのみ利用できます。');
        }

        return $user;
    }

    protected function requireBusinessUnit(): BusinessUnit
    {
        if (! $this->businessUnit instanceof BusinessUnit) {
            throw new LogicException('BusinessBankAccountForm は事業体コンテキストが必要です。');
        }

        return $this->businessUnit;
    }

    protected function requireFiscalYear(): FiscalYear
    {
        if (! $this->fiscalYear instanceof FiscalYear) {
            throw new DomainException('会計年度が選択されていません。');
        }

        return $this->fiscalYear;
    }

    /**
     * @return array{bank_accounts: array<int, array{label: string, opening_balance: int}>}
     */
    private function validateAndNormalizeInputs(): array
    {
        $bankAccounts = $this->inputs['bank_accounts'] ?? [];
        $normalizedBankAccounts = [];
        $invalidIndexes = [];

        foreach ($bankAccounts as $index => $bankAccount) {
            if (! is_array($bankAccount)) {
                $invalidIndexes[] = $index;
                $normalizedBankAccounts[$index] = [
                    'label' => null,
                    'opening_balance' => null,
                ];

                continue;
            }

            $normalizedBankAccounts[$index] = [
                'label' => trim((string) ($bankAccount['label'] ?? '')),
                'opening_balance' => $bankAccount['opening_balance'] ?? null,
            ];
        }

        $validator = Validator::make(
            ['bank_accounts' => $normalizedBankAccounts],
            [
                'bank_accounts' => ['required', 'array', 'min:1'],
                'bank_accounts.*.label' => ['required', 'string', 'max:255'],
                'bank_accounts.*.opening_balance' => ['required', 'integer', 'min:0'],
            ],
            [
                'bank_accounts.required' => __('setup_todos.bank_account.validation.bank_accounts_required'),
                'bank_accounts.min' => __('setup_todos.bank_account.validation.bank_accounts_required'),
                'bank_accounts.*.label.required' => __('setup_todos.bank_account.validation.label_required'),
                'bank_accounts.*.label.max' => __('setup_todos.bank_account.validation.label_max'),
                'bank_accounts.*.opening_balance.required' => __('setup_todos.bank_account.validation.opening_balance_required'),
                'bank_accounts.*.opening_balance.integer' => __('setup_todos.bank_account.validation.opening_balance_integer'),
                'bank_accounts.*.opening_balance.min' => __('setup_todos.bank_account.validation.opening_balance_min'),
            ],
            [
                'bank_accounts' => __('setup_todos.bank_account.form.name_label'),
                'bank_accounts.*.label' => __('setup_todos.bank_account.form.name_label'),
                'bank_accounts.*.opening_balance' => __('setup_todos.bank_account.form.opening_balance_label'),
            ],
        );

        $validator->after(function (ValidationValidator $validator) use ($invalidIndexes): void {
            foreach ($invalidIndexes as $index) {
                $validator->errors()->add(
                    "bank_accounts.$index.label",
                    __('setup_todos.bank_account.validation.invalid_format')
                );
            }
        });

        /** @var array{bank_accounts: array<int, array{label: string, opening_balance: int}>} $validated */
        $validated = $validator->validate();

        return [
            'bank_accounts' => array_values(array_map(
                fn (array $bankAccount): array => [
                    'label' => $bankAccount['label'],
                    'opening_balance' => (int) $bankAccount['opening_balance'],
                ],
                $validated['bank_accounts'],
            )),
        ];
    }

    /**
     * @return Collection<int, string>
     */
    private function registeredBusinessBankNames(): Collection
    {
        return $this->requireBusinessUnit()->bankAccounts()
            ->where('ownership_type', BankAccount::OWNERSHIP_TYPE_BUSINESS)
            ->where('is_active', true)
            ->get()
            ->map(fn (BankAccount $bankAccount): string => $bankAccount->displayName())
            ->values();
    }

    private function resetMessages(): void
    {
        $this->noticeMessage = null;
        $this->errorMessage = null;
    }

    private function mapValidationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('inputs.'.$field, $message);
            }
        }
    }
}
