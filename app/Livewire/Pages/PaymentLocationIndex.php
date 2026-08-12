<?php

namespace App\Livewire\Pages;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\CreditCard;
use App\Models\FiscalYear;
use App\Models\SubAccount;
use App\Models\Todo;
use App\Models\User;
use App\Services\BankAccountCreator;
use App\Services\CashOnHandRegistrationService;
use App\Services\OpeningBalanceUpdater;
use App\Services\PrivateBankAccountRegistrationService;
use App\Services\PrivateCashRegistrationService;
use App\TodoHandlers\BankAccountTodoHandler;
use App\TodoHandlers\BusinessCreditCardTodoHandler;
use App\TodoHandlers\CashOnHandTodoHandler;
use App\TodoHandlers\PrivateBankAccountTodoHandler;
use App\TodoHandlers\PrivateCashTodoHandler;
use App\TodoHandlers\PrivateCreditCardTodoHandler;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use LogicException;

class PaymentLocationIndex extends Component
{
    use AuthorizesBusinessUnitAccess;

    /**
     * @var array<string, array<string, mixed>>
     */
    public array $forms = [];

    public ?string $noticeMessage = null;

    public ?string $errorMessage = null;

    /**
     * @var array<string, string>
     */
    private const SECTION_TODO_TYPES = [
        'business_bank' => Todo::TODO_TYPE_WIZARD_BANK_ACCOUNT,
        'private_bank' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
        'business_cash' => Todo::TODO_TYPE_WIZARD_CASH_ON_HAND,
        'private_cash' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
        'business_credit_card' => Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD,
        'private_credit_card' => Todo::TODO_TYPE_WIZARD_PRIVATE_CREDIT_CARD,
    ];

    public function mount(): void
    {
        $this->forms = collect(array_keys(self::SECTION_TODO_TYPES))
            ->mapWithKeys(fn (string $section): array => [$section => $this->defaultInputs($this->schemaForSection($section))])
            ->all();
    }

    public function addItem(string $section, string $field): void
    {
        $definition = $this->schemaForSection($section)[$field] ?? null;

        if (! is_array($definition) || ($definition['type'] ?? null) !== 'array') {
            return;
        }

        $itemSchema = $definition['item_schema'] ?? null;

        if (! is_array($itemSchema)) {
            return;
        }

        $items = $this->forms[$section][$field] ?? [];

        if (! is_array($items)) {
            $items = [];
        }

        $items[] = $this->defaultItemInputs($itemSchema);
        $this->forms[$section][$field] = array_values($items);
    }

    public function removeItem(string $section, string $field, int $index): void
    {
        $items = $this->forms[$section][$field] ?? null;

        if (! is_array($items) || ! array_key_exists($index, $items)) {
            return;
        }

        unset($items[$index]);
        $this->forms[$section][$field] = array_values($items);
    }

    public function submit(string $section): void
    {
        $this->resetMessages();
        $this->clearSectionErrors($section);

        try {
            $validatedInputs = $this->handlerForSection($section)->validate(
                $this->todoForSection($section),
                $this->forms[$section] ?? [],
            );

            DB::transaction(function () use ($section, $validatedInputs): void {
                $this->persistSection($section, $validatedInputs);
            });

            $this->forms[$section] = $this->defaultInputs($this->schemaForSection($section));
            $this->noticeMessage = __('payment_locations.notices.saved', [
                'label' => __('payment_locations.sections.'.$section.'.short'),
            ]);
        } catch (ValidationException $exception) {
            $this->mapValidationErrors($section, $exception);
        } catch (AuthorizationException|DomainException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    public function render(): View
    {
        return view('livewire.pages.payment-location-index', [
            'sections' => $this->sections(),
        ]);
    }

    /**
     * @return array<int, array{
     *     key: string,
     *     title: string,
     *     description: string,
     *     translation_prefix: string,
     *     input_key: string,
     *     form_kind: string,
     *     schema: array<string, mixed>,
     *     registered_names: array<int, string>
     * }>
     */
    private function sections(): array
    {
        $fiscalYear = $this->selectedFiscalYear();
        $date = $fiscalYear?->start_date?->format('Y/n/j');

        return [
            [
                'key' => 'business_bank',
                'title' => __('payment_locations.sections.business_bank.title'),
                'description' => __('setup_todos.bank_account.form.description', ['date' => $date]),
                'translation_prefix' => 'setup_todos.bank_account.form',
                'input_key' => 'bank_accounts',
                'form_kind' => 'label_with_balance',
                'schema' => $this->schemaForSection('business_bank'),
                'registered_names' => $this->registeredBusinessBankNames()->all(),
            ],
            [
                'key' => 'business_cash',
                'title' => __('payment_locations.sections.business_cash.title'),
                'description' => __('setup_todos.cash_on_hand.form.description'),
                'translation_prefix' => 'setup_todos.cash_on_hand.form',
                'input_key' => 'cash_accounts',
                'form_kind' => 'label_with_balance',
                'schema' => $this->schemaForSection('business_cash'),
                'registered_names' => $this->registeredBusinessCashNames()->all(),
            ],
            [
                'key' => 'business_credit_card',
                'title' => __('payment_locations.sections.business_credit_card.title'),
                'description' => __('setup_todos.business_credit_card.form.description'),
                'translation_prefix' => 'setup_todos.business_credit_card.form',
                'input_key' => 'credit_cards',
                'form_kind' => 'credit_card',
                'schema' => $this->schemaForSection('business_credit_card'),
                'registered_names' => $this->registeredBusinessCreditCardNames()->all(),
            ],
            [
                'key' => 'private_bank',
                'title' => __('payment_locations.sections.private_bank.title'),
                'description' => __('setup_todos.private_bank_account.form.description'),
                'translation_prefix' => 'setup_todos.private_bank_account.form',
                'input_key' => 'bank_accounts',
                'form_kind' => 'label_only',
                'schema' => $this->schemaForSection('private_bank'),
                'registered_names' => $this->registeredPrivateBankNames()->all(),
            ],
            [
                'key' => 'private_cash',
                'title' => __('payment_locations.sections.private_cash.title'),
                'description' => __('setup_todos.private_cash.form.description'),
                'translation_prefix' => 'setup_todos.private_cash.form',
                'input_key' => 'cash_accounts',
                'form_kind' => 'label_only',
                'schema' => $this->schemaForSection('private_cash'),
                'registered_names' => $this->registeredPrivateCashNames()->all(),
            ],
            [
                'key' => 'private_credit_card',
                'title' => __('payment_locations.sections.private_credit_card.title'),
                'description' => __('setup_todos.private_credit_card.form.description'),
                'translation_prefix' => 'setup_todos.private_credit_card.form',
                'input_key' => 'credit_cards',
                'form_kind' => 'credit_card',
                'schema' => $this->schemaForSection('private_credit_card'),
                'registered_names' => $this->registeredPrivateCreditCardNames()->all(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $validatedInputs
     */
    private function persistSection(string $section, array $validatedInputs): void
    {
        $user = $this->currentUser();
        $businessUnit = $this->selectedBusinessUnit();

        if (! $businessUnit instanceof BusinessUnit) {
            throw new DomainException('事業体が選択されていません。');
        }

        $this->authorizeBusinessUnitAccess($businessUnit, $user, 'この事業体の設定を更新する権限がありません。');

        match ($section) {
            'business_bank' => $this->registerBusinessBankAccounts($businessUnit, $this->requiredFiscalYear(), $validatedInputs, $user),
            'private_bank' => $this->privateBankAccountRegistrationService()->register($businessUnit, $validatedInputs['bank_accounts'], $user),
            'business_cash' => $this->cashOnHandRegistrationService()->register($businessUnit, $this->requiredFiscalYear(), $validatedInputs['cash_accounts'], $user),
            'private_cash' => $this->privateCashRegistrationService()->register($businessUnit, $validatedInputs['cash_accounts'], $user),
            'business_credit_card', 'private_credit_card' => $this->registerCreditCards($businessUnit, $validatedInputs, $user),
            default => throw new DomainException('未対応の登録種別です。'),
        };
    }

    /**
     * @param  array<string, mixed>  $validatedInputs
     */
    private function registerBusinessBankAccounts(
        BusinessUnit $businessUnit,
        FiscalYear $fiscalYear,
        array $validatedInputs,
        User $actor,
    ): void {
        $createdBankAccounts = array_map(
            fn (array $bankAccount): array => [
                'bank_account' => $this->bankAccountCreator()->create(
                    $businessUnit,
                    $bankAccount['label'],
                    null,
                    null,
                    $actor,
                ),
                'opening_balance' => $bankAccount['opening_balance'],
            ],
            $validatedInputs['bank_accounts'],
        );

        $this->openingBalanceUpdater()->update($fiscalYear, $createdBankAccounts, $actor);
    }

    /**
     * @param  array<string, mixed>  $validatedInputs
     */
    private function registerCreditCards(BusinessUnit $businessUnit, array $validatedInputs, User $actor): void
    {
        foreach ($validatedInputs['credit_cards'] as $creditCard) {
            $businessUnit->createCreditCard($creditCard, $actor);
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function schemaForSection(string $section): array
    {
        return $this->handlerForSection($section)->inputSchema($this->todoForSection($section));
    }

    private function handlerForSection(string $section): object
    {
        return match ($section) {
            'business_bank' => app(BankAccountTodoHandler::class),
            'private_bank' => app(PrivateBankAccountTodoHandler::class),
            'business_cash' => app(CashOnHandTodoHandler::class),
            'private_cash' => app(PrivateCashTodoHandler::class),
            'business_credit_card' => app(BusinessCreditCardTodoHandler::class),
            'private_credit_card' => app(PrivateCreditCardTodoHandler::class),
            default => throw new DomainException('未対応の登録種別です。'),
        };
    }

    private function todoForSection(string $section): Todo
    {
        $businessUnit = $this->selectedBusinessUnit();

        if (! $businessUnit instanceof BusinessUnit) {
            throw new DomainException('事業体が選択されていません。');
        }

        $todo = new Todo([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $this->selectedFiscalYear()?->id,
            'todo_type' => self::SECTION_TODO_TYPES[$section] ?? null,
            'status' => Todo::STATUS_PENDING,
        ]);

        $todo->setRelation('businessUnit', $businessUnit);

        if ($this->selectedFiscalYear() instanceof FiscalYear) {
            $todo->setRelation('fiscalYear', $this->selectedFiscalYear());
        }

        return $todo;
    }

    /**
     * @param  array<string, array<string, mixed>>  $schema
     * @return array<string, mixed>
     */
    private function defaultInputs(array $schema): array
    {
        $defaults = [];

        foreach ($schema as $field => $definition) {
            if (($definition['type'] ?? 'text') === 'array') {
                $itemSchema = $definition['item_schema'] ?? [];
                $defaults[$field] = [$this->defaultItemInputs(is_array($itemSchema) ? $itemSchema : [])];

                continue;
            }

            $defaults[$field] = $this->defaultScalarValue($definition);
        }

        return $defaults;
    }

    /**
     * @param  array<string, array<string, mixed>>  $schema
     * @return array<string, mixed>
     */
    private function defaultItemInputs(array $schema): array
    {
        $defaults = [];

        foreach ($schema as $field => $definition) {
            $defaults[$field] = $this->defaultScalarValue($definition);
        }

        return $defaults;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function defaultScalarValue(array $definition): mixed
    {
        return match ($definition['type'] ?? 'text') {
            'boolean' => false,
            'number' => null,
            default => '',
        };
    }

    private function selectedBusinessUnit(): ?BusinessUnit
    {
        return $this->currentUser()->selectedBusinessUnit;
    }

    private function selectedFiscalYear(): ?FiscalYear
    {
        return $this->selectedBusinessUnit()?->currentFiscalYear;
    }

    private function requiredFiscalYear(): FiscalYear
    {
        $fiscalYear = $this->selectedFiscalYear();

        if (! $fiscalYear instanceof FiscalYear) {
            throw new DomainException('会計年度が選択されていません。');
        }

        $this->authorizeBusinessUnitAccess($fiscalYear, $this->currentUser(), 'この会計年度の設定を更新する権限がありません。');

        return $fiscalYear;
    }

    private function currentUser(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('PaymentLocationIndex は認証済みユーザーからのみ利用できます。');
        }

        return $user;
    }

    /**
     * @return Collection<int, string>
     */
    private function registeredBusinessBankNames(): Collection
    {
        $businessUnit = $this->selectedBusinessUnit();

        if (! $businessUnit instanceof BusinessUnit) {
            return collect();
        }

        return $businessUnit->bankAccounts()
            ->where('ownership_type', BankAccount::OWNERSHIP_TYPE_BUSINESS)
            ->where('is_active', true)
            ->get()
            ->map(fn (BankAccount $bankAccount): string => $bankAccount->displayName())
            ->values();
    }

    /**
     * @return Collection<int, string>
     */
    private function registeredPrivateBankNames(): Collection
    {
        $businessUnit = $this->selectedBusinessUnit();

        if (! $businessUnit instanceof BusinessUnit) {
            return collect();
        }

        return $businessUnit->bankAccounts()
            ->where('ownership_type', BankAccount::OWNERSHIP_TYPE_PERSONAL)
            ->where('is_active', true)
            ->get()
            ->map(fn (BankAccount $bankAccount): string => $bankAccount->displayName())
            ->values();
    }

    /**
     * @return Collection<int, string>
     */
    private function registeredBusinessCashNames(): Collection
    {
        $businessUnit = $this->selectedBusinessUnit();
        $cashAccount = $businessUnit?->getAccountByName('現金');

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

    /**
     * @return Collection<int, string>
     */
    private function registeredPrivateCashNames(): Collection
    {
        $businessUnit = $this->selectedBusinessUnit();
        $ownerLoanAccount = $businessUnit?->getAccountByName('事業主借');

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

    /**
     * @return Collection<int, string>
     */
    private function registeredBusinessCreditCardNames(): Collection
    {
        $businessUnit = $this->selectedBusinessUnit();

        if (! $businessUnit instanceof BusinessUnit) {
            return collect();
        }

        return $businessUnit->creditCards()
            ->where('ownership_type', CreditCard::OWNERSHIP_TYPE_BUSINESS)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (CreditCard $creditCard): string => $creditCard->name)
            ->values();
    }

    /**
     * @return Collection<int, string>
     */
    private function registeredPrivateCreditCardNames(): Collection
    {
        $businessUnit = $this->selectedBusinessUnit();

        if (! $businessUnit instanceof BusinessUnit) {
            return collect();
        }

        return $businessUnit->creditCards()
            ->where('ownership_type', CreditCard::OWNERSHIP_TYPE_PERSONAL)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (CreditCard $creditCard): string => $creditCard->name)
            ->values();
    }

    private function bankAccountCreator(): BankAccountCreator
    {
        return app(BankAccountCreator::class);
    }

    private function openingBalanceUpdater(): OpeningBalanceUpdater
    {
        return app(OpeningBalanceUpdater::class);
    }

    private function privateBankAccountRegistrationService(): PrivateBankAccountRegistrationService
    {
        return app(PrivateBankAccountRegistrationService::class);
    }

    private function cashOnHandRegistrationService(): CashOnHandRegistrationService
    {
        return app(CashOnHandRegistrationService::class);
    }

    private function privateCashRegistrationService(): PrivateCashRegistrationService
    {
        return app(PrivateCashRegistrationService::class);
    }

    private function resetMessages(): void
    {
        $this->noticeMessage = null;
        $this->errorMessage = null;
    }

    private function clearSectionErrors(string $section): void
    {
        $errorBag = $this->getErrorBag();

        foreach (array_keys($errorBag->toArray()) as $key) {
            if (str_starts_with($key, 'forms.'.$section.'.')) {
                $errorBag->forget($key);
            }
        }

        $this->setErrorBag($errorBag);
    }

    private function mapValidationErrors(string $section, ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('forms.'.$section.'.'.$field, $message);
            }
        }
    }
}
