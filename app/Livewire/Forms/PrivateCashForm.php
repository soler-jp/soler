<?php

namespace App\Livewire\Forms;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CreditCard;
use App\Models\FiscalYear;
use App\Models\SubAccount;
use App\Models\Todo;
use App\Models\User;
use App\Services\PrivateCashRegistrationService;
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

class PrivateCashForm extends Component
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
            throw new LogicException('PrivateCashForm は事業体コンテキストが必要です。');
        }

        $this->authorizeBusinessUnitAccess(
            $this->businessUnit,
            $this->currentUser(),
            'この事業体のプライベート現金を参照する権限がありません。'
        );

        $this->inputs = $this->defaultInputs();
    }

    public function addItem(string $field): void
    {
        if ($field !== 'cash_accounts') {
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
        PrivateCashRegistrationService $registrationService,
        TodoService $todoService,
    ): mixed {
        $this->resetMessages();
        $this->resetErrorBag();

        try {
            $validatedInputs = $this->validateAndNormalizeInputs();

            if ($this->todo instanceof Todo) {
                DB::transaction(function () use ($registrationService, $todoService, $validatedInputs): void {
                    $registrationService->register(
                        $this->requireBusinessUnit(),
                        $validatedInputs['cash_accounts'],
                        $this->currentUser(),
                    );

                    $todoService->complete($this->todo, $this->currentUser());
                });

                session()->flash('message', __('setup_todos.common.todo_completed_flash'));

                return $this->redirect(route('dashboard'));
            }

            DB::transaction(function () use ($registrationService, $validatedInputs): void {
                $registrationService->register(
                    $this->requireBusinessUnit(),
                    $validatedInputs['cash_accounts'],
                    $this->currentUser(),
                );
            });

            $this->inputs = $this->defaultInputs();
            $this->noticeMessage = __('payment_locations.notices.saved', [
                'label' => __('payment_locations.sections.private_cash.short'),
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
        return view('livewire.forms.private-cash-form', [
            'isTodoMode' => $this->todo instanceof Todo,
            'registeredNames' => $this->registeredPrivateCashNames(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultInputs(): array
    {
        return [
            'cash_accounts' => [$this->defaultItemInputs()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultItemInputs(): array
    {
        return [
            'label' => '',
        ];
    }

    protected function currentUser(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('PrivateCashForm は認証済みユーザーからのみ利用できます。');
        }

        return $user;
    }

    protected function requireBusinessUnit(): BusinessUnit
    {
        if (! $this->businessUnit instanceof BusinessUnit) {
            throw new LogicException('PrivateCashForm は事業体コンテキストが必要です。');
        }

        return $this->businessUnit;
    }

    /**
     * @return array{cash_accounts: array<int, array{label: string}>}
     */
    private function validateAndNormalizeInputs(): array
    {
        $cashAccounts = $this->inputs['cash_accounts'] ?? [];
        $normalizedCashAccounts = [];
        $invalidIndexes = [];

        foreach ($cashAccounts as $index => $cashAccount) {
            if (! is_array($cashAccount)) {
                $invalidIndexes[] = $index;
                $normalizedCashAccounts[$index] = ['label' => null];

                continue;
            }

            $normalizedCashAccounts[$index] = [
                'label' => trim((string) ($cashAccount['label'] ?? '')),
            ];
        }

        $validator = Validator::make(
            ['cash_accounts' => $normalizedCashAccounts],
            [
                'cash_accounts' => ['required', 'array', 'min:1'],
                'cash_accounts.*.label' => ['required', 'string', 'max:255'],
            ],
            [
                'cash_accounts.required' => __('setup_todos.private_cash.validation.cash_accounts_required'),
                'cash_accounts.min' => __('setup_todos.private_cash.validation.cash_accounts_required'),
                'cash_accounts.*.label.required' => __('setup_todos.private_cash.validation.label_required'),
                'cash_accounts.*.label.max' => __('setup_todos.private_cash.validation.label_max'),
            ],
            [
                'cash_accounts' => __('setup_todos.private_cash.form.name_label'),
                'cash_accounts.*.label' => __('setup_todos.private_cash.form.name_label'),
            ],
        );

        $validator->after(function (ValidationValidator $validator) use ($invalidIndexes): void {
            foreach ($invalidIndexes as $index) {
                $validator->errors()->add(
                    "cash_accounts.$index.label",
                    __('setup_todos.private_cash.validation.invalid_format')
                );
            }
        });

        /** @var array{cash_accounts: array<int, array{label: string}>} $validated */
        $validated = $validator->validate();

        return [
            'cash_accounts' => array_values($validated['cash_accounts']),
        ];
    }

    /**
     * @return Collection<int, string>
     */
    private function registeredPrivateCashNames(): Collection
    {
        $businessUnit = $this->requireBusinessUnit();
        $ownerLoanAccount = $businessUnit->getAccountByName('事業主借');

        if ($ownerLoanAccount === null) {
            return collect();
        }

        $mappedBankSubAccountIds = $businessUnit->bankAccounts()
            ->where('ownership_type', BankAccount::OWNERSHIP_TYPE_PERSONAL)
            ->pluck('sub_account_id');

        $mappedCreditCardSubAccountIds = $businessUnit->creditCards()
            ->where('ownership_type', CreditCard::OWNERSHIP_TYPE_PERSONAL)
            ->whereNotNull('owner_draw_sub_account_id')
            ->pluck('owner_draw_sub_account_id');

        return $ownerLoanAccount->subAccounts()
            ->where('name', '!=', $ownerLoanAccount->name)
            ->whereNotIn('id', $mappedBankSubAccountIds)
            ->whereNotIn('id', $mappedCreditCardSubAccountIds)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SubAccount $subAccount): string => $subAccount->displayName())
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
