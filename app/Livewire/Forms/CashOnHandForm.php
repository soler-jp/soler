<?php

namespace App\Livewire\Forms;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\SubAccount;
use App\Models\Todo;
use App\Models\User;
use App\Services\CashOnHandRegistrationService;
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

class CashOnHandForm extends Component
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
            throw new LogicException('CashOnHandForm は事業体コンテキストが必要です。');
        }

        $this->authorizeBusinessUnitAccess(
            $this->businessUnit,
            $this->currentUser(),
            'この事業体の事業用現金を参照する権限がありません。'
        );

        if ($this->fiscalYear instanceof FiscalYear) {
            $this->authorizeBusinessUnitAccess(
                $this->fiscalYear,
                $this->currentUser(),
                'この会計年度の事業用現金を参照する権限がありません。'
            );
        }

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
        CashOnHandRegistrationService $registrationService,
        TodoService $todoService,
    ): mixed {
        $this->resetMessages();
        $this->resetErrorBag();

        try {
            $validatedInputs = $this->validateAndNormalizeInputs();

            DB::transaction(function () use ($registrationService, $todoService, $validatedInputs): void {
                $registrationService->register(
                    $this->requireBusinessUnit(),
                    $this->requireFiscalYear(),
                    $validatedInputs['cash_accounts'],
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
                'label' => __('payment_locations.sections.business_cash.short'),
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
        return view('livewire.forms.cash-on-hand-form', [
            'isTodoMode' => $this->todo instanceof Todo,
            'registeredNames' => $this->registeredBusinessCashNames(),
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
            'opening_balance' => null,
        ];
    }

    protected function currentUser(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('CashOnHandForm は認証済みユーザーからのみ利用できます。');
        }

        return $user;
    }

    protected function requireBusinessUnit(): BusinessUnit
    {
        if (! $this->businessUnit instanceof BusinessUnit) {
            throw new LogicException('CashOnHandForm は事業体コンテキストが必要です。');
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
     * @return array{cash_accounts: array<int, array{label: string, opening_balance: int}>}
     */
    private function validateAndNormalizeInputs(): array
    {
        $cashAccounts = $this->inputs['cash_accounts'] ?? [];
        $normalizedCashAccounts = [];
        $invalidIndexes = [];

        foreach ($cashAccounts as $index => $cashAccount) {
            if (! is_array($cashAccount)) {
                $invalidIndexes[] = $index;
                $normalizedCashAccounts[$index] = [
                    'label' => null,
                    'opening_balance' => null,
                ];

                continue;
            }

            $normalizedCashAccounts[$index] = [
                'label' => trim((string) ($cashAccount['label'] ?? '')),
                'opening_balance' => $cashAccount['opening_balance'] ?? null,
            ];
        }

        $validator = Validator::make(
            ['cash_accounts' => $normalizedCashAccounts],
            [
                'cash_accounts' => ['required', 'array', 'min:1'],
                'cash_accounts.*.label' => ['required', 'string', 'max:255'],
                'cash_accounts.*.opening_balance' => ['required', 'integer', 'min:0'],
            ],
            [
                'cash_accounts.required' => __('setup_todos.cash_on_hand.validation.cash_accounts_required'),
                'cash_accounts.min' => __('setup_todos.cash_on_hand.validation.cash_accounts_required'),
                'cash_accounts.*.label.required' => __('setup_todos.cash_on_hand.validation.label_required'),
                'cash_accounts.*.label.max' => __('setup_todos.cash_on_hand.validation.label_max'),
                'cash_accounts.*.opening_balance.required' => __('setup_todos.cash_on_hand.validation.opening_balance_required'),
                'cash_accounts.*.opening_balance.integer' => __('setup_todos.cash_on_hand.validation.opening_balance_integer'),
                'cash_accounts.*.opening_balance.min' => __('setup_todos.cash_on_hand.validation.opening_balance_min'),
            ],
            [
                'cash_accounts' => __('setup_todos.cash_on_hand.form.item_label'),
                'cash_accounts.*.label' => __('setup_todos.cash_on_hand.form.name_label'),
                'cash_accounts.*.opening_balance' => __('setup_todos.cash_on_hand.form.opening_balance_label'),
            ],
        );

        $validator->after(function (ValidationValidator $validator) use ($invalidIndexes): void {
            foreach ($invalidIndexes as $index) {
                $validator->errors()->add(
                    "cash_accounts.$index.label",
                    __('setup_todos.cash_on_hand.validation.invalid_format')
                );
            }
        });

        /** @var array{cash_accounts: array<int, array{label: string, opening_balance: int}>} $validated */
        $validated = $validator->validate();

        return [
            'cash_accounts' => array_values(array_map(
                fn (array $cashAccount): array => [
                    'label' => trim($cashAccount['label']),
                    'opening_balance' => (int) $cashAccount['opening_balance'],
                ],
                $validated['cash_accounts'],
            )),
        ];
    }

    /**
     * @return Collection<int, string>
     */
    private function registeredBusinessCashNames(): Collection
    {
        $cashAccount = $this->requireBusinessUnit()->getAccountByName('現金');

        if ($cashAccount === null) {
            return collect();
        }

        return $cashAccount->subAccounts()
            ->where('name', '!=', $cashAccount->name)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SubAccount $subAccount): string => $subAccount->displayName())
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
