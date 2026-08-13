<?php

namespace App\Livewire\Forms;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\Todo;
use App\Models\User;
use App\Services\PrivateBankAccountRegistrationService;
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

class PrivateBankAccountForm extends Component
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
            throw new LogicException('PrivateBankAccountForm は事業体コンテキストが必要です。');
        }

        $this->authorizeBusinessUnitAccess(
            $this->businessUnit,
            $this->currentUser(),
            'この事業体のプライベート口座を参照する権限がありません。'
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
        PrivateBankAccountRegistrationService $registrationService,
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
                        $validatedInputs['bank_accounts'],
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
                    $validatedInputs['bank_accounts'],
                    $this->currentUser(),
                );
            });

            $this->inputs = $this->defaultInputs();
            $this->noticeMessage = __('payment_locations.notices.saved', [
                'label' => __('payment_locations.sections.private_bank.short'),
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
        return view('livewire.forms.private-bank-account-form', [
            'isTodoMode' => $this->todo instanceof Todo,
            'registeredNames' => $this->registeredPrivateBankNames(),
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
        ];
    }

    protected function currentUser(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('PrivateBankAccountForm は認証済みユーザーからのみ利用できます。');
        }

        return $user;
    }

    protected function requireBusinessUnit(): BusinessUnit
    {
        if (! $this->businessUnit instanceof BusinessUnit) {
            throw new LogicException('PrivateBankAccountForm は事業体コンテキストが必要です。');
        }

        return $this->businessUnit;
    }

    /**
     * @return array{bank_accounts: array<int, array{label: string}>}
     */
    protected function validateAndNormalizeInputs(): array
    {
        $bankAccounts = $this->inputs['bank_accounts'] ?? [];
        $normalizedBankAccounts = [];
        $invalidIndexes = [];

        foreach ($bankAccounts as $index => $bankAccount) {
            if (! is_array($bankAccount)) {
                $invalidIndexes[] = $index;
                $normalizedBankAccounts[$index] = ['label' => null];

                continue;
            }

            $normalizedBankAccounts[$index] = [
                'label' => trim((string) ($bankAccount['label'] ?? '')),
            ];
        }

        $validator = Validator::make(
            ['bank_accounts' => $normalizedBankAccounts],
            [
                'bank_accounts' => ['required', 'array', 'min:1'],
                'bank_accounts.*.label' => ['required', 'string', 'max:255'],
            ],
            [
                'bank_accounts.required' => __('setup_todos.private_bank_account.validation.bank_accounts_required'),
                'bank_accounts.min' => __('setup_todos.private_bank_account.validation.bank_accounts_required'),
                'bank_accounts.*.label.required' => __('setup_todos.private_bank_account.validation.label_required'),
                'bank_accounts.*.label.max' => __('setup_todos.private_bank_account.validation.label_max'),
            ],
            [
                'bank_accounts' => __('setup_todos.private_bank_account.form.name_label'),
                'bank_accounts.*.label' => __('setup_todos.private_bank_account.form.name_label'),
            ],
        );

        $validator->after(function (ValidationValidator $validator) use ($invalidIndexes): void {
            foreach ($invalidIndexes as $index) {
                $validator->errors()->add(
                    "bank_accounts.$index.label",
                    __('setup_todos.private_bank_account.validation.invalid_format')
                );
            }
        });

        /** @var array{bank_accounts: array<int, array{label: string}>} $validated */
        $validated = $validator->validate();

        return [
            'bank_accounts' => array_values($validated['bank_accounts']),
        ];
    }

    /**
     * @return Collection<int, string>
     */
    protected function registeredPrivateBankNames(): Collection
    {
        return $this->requireBusinessUnit()->bankAccounts()
            ->where('ownership_type', BankAccount::OWNERSHIP_TYPE_PERSONAL)
            ->where('is_active', true)
            ->get()
            ->map(fn (BankAccount $bankAccount): string => $bankAccount->displayName())
            ->values();
    }

    protected function resetMessages(): void
    {
        $this->noticeMessage = null;
        $this->errorMessage = null;
    }

    protected function mapValidationErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('inputs.'.$field, $message);
            }
        }
    }
}
