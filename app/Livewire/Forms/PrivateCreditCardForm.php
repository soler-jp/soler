<?php

namespace App\Livewire\Forms;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BusinessUnit;
use App\Models\CreditCard;
use App\Models\Todo;
use App\Models\User;
use App\Services\TodoService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidationValidator;
use Livewire\Component;
use LogicException;

class PrivateCreditCardForm extends Component
{
    use AuthorizesBusinessUnitAccess;

    public ?Todo $todo = null;

    public ?BusinessUnit $businessUnit = null;

    /**
     * @var array<string, mixed>
     */
    public array $inputs = [];

    public ?string $noticeMessage = null;

    public ?string $errorMessage = null;

    private const ISSUER_OPTIONS = [
        'orico' => 'Orico',
        'aeon' => 'イオンカード',
        'rakuten' => '楽天カード',
        'saison' => 'セゾンカード',
        'other' => 'その他',
    ];

    private const NETWORK_OPTIONS = [
        'mastercard' => 'Mastercard',
        'visa' => 'VISA',
        'jcb' => 'JCB',
        'other' => 'その他',
    ];

    public function mount(?Todo $todo = null, ?BusinessUnit $businessUnit = null): void
    {
        $this->todo = $todo;
        $this->businessUnit = $businessUnit;

        if ($this->todo instanceof Todo) {
            $this->todo->loadMissing('businessUnit');
            $this->businessUnit = $this->todo->businessUnit;
        }

        if (! $this->businessUnit instanceof BusinessUnit) {
            throw new LogicException('PrivateCreditCardForm は事業体コンテキストが必要です。');
        }

        $this->authorizeBusinessUnitAccess(
            $this->businessUnit,
            $this->currentUser(),
            'この事業体のクレジットカードを参照する権限がありません。'
        );

        $this->inputs = $this->defaultInputs();
    }

    public function addItem(string $field): void
    {
        if ($field !== 'credit_cards') {
            return;
        }

        $items = $this->inputs[$field] ?? [];

        if (! is_array($items)) {
            $items = [];
        }

        $items[] = $this->defaultItemInputs();
        $this->inputs[$field] = array_values($items);
    }

    public function submit(TodoService $todoService): mixed
    {
        $this->resetMessages();
        $this->resetErrorBag();

        try {
            $validatedInputs = $this->validateAndNormalizeInputs();

            DB::transaction(function () use ($validatedInputs, $todoService): void {
                $this->registerCreditCards($validatedInputs['credit_cards']);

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
                'label' => __('payment_locations.sections.private_credit_card.short'),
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
        return view('livewire.forms.private-credit-card-form', [
            'isTodoMode' => $this->todo instanceof Todo,
            'itemSchema' => $this->itemSchema(),
            'registeredNames' => $this->registeredPrivateCreditCardNames(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultInputs(): array
    {
        return [
            'credit_cards' => [$this->defaultItemInputs()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultItemInputs(): array
    {
        return [
            'issuer_key' => '',
            'issuer_other' => '',
            'network' => '',
            'last_four' => '',
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function itemSchema(): array
    {
        return [
            'credit_cards' => [
                'label' => __('setup_todos.private_credit_card.form.item_label'),
                'type' => 'array',
                'item_schema' => [
                    'issuer_key' => [
                        'label' => __('setup_todos.private_credit_card.form.issuer_label'),
                        'type' => 'text',
                        'options' => self::ISSUER_OPTIONS,
                    ],
                    'issuer_other' => [
                        'label' => __('setup_todos.private_credit_card.form.issuer_other_label'),
                        'type' => 'text',
                    ],
                    'network' => [
                        'label' => __('setup_todos.private_credit_card.form.network_label'),
                        'type' => 'text',
                        'options' => self::NETWORK_OPTIONS,
                    ],
                    'last_four' => [
                        'label' => __('setup_todos.private_credit_card.form.last_four_label'),
                        'type' => 'text',
                    ],
                ],
            ],
        ];
    }

    protected function currentUser(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('PrivateCreditCardForm は認証済みユーザーからのみ利用できます。');
        }

        return $user;
    }

    protected function requireBusinessUnit(): BusinessUnit
    {
        if (! $this->businessUnit instanceof BusinessUnit) {
            throw new LogicException('PrivateCreditCardForm は事業体コンテキストが必要です。');
        }

        return $this->businessUnit;
    }

    /**
     * @return array{credit_cards: array<int, array{issuer_key: string, issuer_other?: string, network: string, last_four?: string|null}>}
     */
    private function validateAndNormalizeInputs(): array
    {
        $creditCards = $this->inputs['credit_cards'] ?? [];
        $normalizedCreditCards = [];
        $invalidIndexes = [];

        foreach ($creditCards as $index => $creditCard) {
            if (! is_array($creditCard)) {
                $invalidIndexes[] = $index;
                $normalizedCreditCards[$index] = [
                    'issuer_key' => null,
                    'issuer_other' => null,
                    'network' => null,
                    'last_four' => null,
                ];

                continue;
            }

            $normalizedCreditCards[$index] = [
                'issuer_key' => $creditCard['issuer_key'] ?? null,
                'issuer_other' => trim((string) ($creditCard['issuer_other'] ?? '')),
                'network' => $creditCard['network'] ?? null,
                'last_four' => trim((string) ($creditCard['last_four'] ?? '')),
            ];
        }

        $validator = Validator::make(
            ['credit_cards' => $normalizedCreditCards],
            $this->validationRules(),
            $this->messages(),
            $this->labels(),
        );

        $validator->after(function (ValidationValidator $validator) use ($invalidIndexes, $normalizedCreditCards): void {
            foreach ($invalidIndexes as $index) {
                $validator->errors()->add(
                    "credit_cards.$index.issuer_key",
                    __('setup_todos.private_credit_card.validation.invalid_format')
                );
            }

            $generatedNames = [];
            $businessUnit = $this->requireBusinessUnit();
            $businessUnit->loadMissing('creditCards');

            foreach ($normalizedCreditCards as $index => $creditCard) {
                $issuerKey = $creditCard['issuer_key'] ?? null;
                $issuerOther = trim((string) ($creditCard['issuer_other'] ?? ''));
                $networkKey = $creditCard['network'] ?? null;
                $lastFour = trim((string) ($creditCard['last_four'] ?? ''));

                if ($issuerKey === 'other' && $issuerOther === '') {
                    $validator->errors()->add(
                        "credit_cards.$index.issuer_other",
                        __('setup_todos.private_credit_card.validation.issuer_other_required')
                    );
                }

                if (! is_string($issuerKey) || ! is_string($networkKey)) {
                    continue;
                }

                if (! array_key_exists($issuerKey, self::ISSUER_OPTIONS) || ! array_key_exists($networkKey, self::NETWORK_OPTIONS)) {
                    continue;
                }

                if ($issuerKey === 'other' && $issuerOther === '') {
                    continue;
                }

                $name = $this->buildCardName($issuerKey, $issuerOther, $networkKey, $lastFour !== '' ? $lastFour : null);

                if (in_array($name, $generatedNames, true)) {
                    $validator->errors()->add(
                        "credit_cards.$index.last_four",
                        __('setup_todos.private_credit_card.validation.duplicate_name')
                    );

                    continue;
                }

                $generatedNames[] = $name;

                if ($businessUnit->creditCards->contains('name', $name)) {
                    $validator->errors()->add(
                        "credit_cards.$index.last_four",
                        __('setup_todos.private_credit_card.validation.duplicate_name_existing')
                    );
                }
            }
        });

        /** @var array{credit_cards: array<int, array{issuer_key: string, issuer_other?: string, network: string, last_four?: string|null}>} $validated */
        $validated = $validator->validate();

        return [
            'credit_cards' => array_map(function (array $creditCard): array {
                $issuerKey = $creditCard['issuer_key'];
                $issuerOther = trim((string) ($creditCard['issuer_other'] ?? ''));
                $networkKey = $creditCard['network'];
                $lastFour = trim((string) ($creditCard['last_four'] ?? ''));

                return [
                    'name' => $this->buildCardName($issuerKey, $issuerOther, $networkKey, $lastFour !== '' ? $lastFour : null),
                    'issuer_name' => $this->issuerName($issuerKey, $issuerOther),
                    'network' => $this->storedNetworkValue($networkKey),
                    'last_four' => $lastFour !== '' ? $lastFour : null,
                    'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
                    'parser_key' => $this->parserKey($issuerKey),
                    'is_active' => true,
                ];
            }, $validated['credit_cards']),
        ];
    }

    /**
     * @return array<string, list<string|Rule>>
     */
    private function validationRules(): array
    {
        return [
            'credit_cards' => ['required', 'array', 'min:1'],
            'credit_cards.*.issuer_key' => ['required', 'string', Rule::in(array_keys(self::ISSUER_OPTIONS))],
            'credit_cards.*.issuer_other' => ['nullable', 'string', 'max:255'],
            'credit_cards.*.network' => ['required', 'string', Rule::in(array_keys(self::NETWORK_OPTIONS))],
            'credit_cards.*.last_four' => ['nullable', 'digits:4'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function labels(): array
    {
        return [
            'credit_cards' => __('setup_todos.private_credit_card.form.item_label'),
            'credit_cards.*.issuer_key' => __('setup_todos.private_credit_card.form.issuer_label'),
            'credit_cards.*.issuer_other' => __('setup_todos.private_credit_card.form.issuer_other_label'),
            'credit_cards.*.network' => __('setup_todos.private_credit_card.form.network_label'),
            'credit_cards.*.last_four' => __('setup_todos.private_credit_card.form.last_four_label'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'credit_cards.required' => __('setup_todos.private_credit_card.validation.credit_cards_required'),
            'credit_cards.array' => __('setup_todos.private_credit_card.validation.invalid_format'),
            'credit_cards.min' => __('setup_todos.private_credit_card.validation.credit_cards_required'),
            'credit_cards.*.issuer_key.required' => __('setup_todos.private_credit_card.validation.issuer_required'),
            'credit_cards.*.network.required' => __('setup_todos.private_credit_card.validation.network_required'),
            'credit_cards.*.last_four.digits' => __('setup_todos.private_credit_card.validation.last_four_digits'),
        ];
    }

    private function registerCreditCards(array $creditCards): void
    {
        $businessUnit = $this->requireBusinessUnit();
        $actor = $this->currentUser();

        foreach ($creditCards as $creditCard) {
            $businessUnit->createCreditCard($creditCard, $actor);
        }
    }

    private function buildCardName(string $issuerKey, string $issuerOther, string $networkKey, ?string $lastFour): string
    {
        $name = $this->issuerName($issuerKey, $issuerOther).' '.$this->networkLabel($networkKey);

        if ($lastFour !== null) {
            $name .= ' ('.$lastFour.')';
        }

        return $name;
    }

    private function issuerName(string $issuerKey, string $issuerOther): string
    {
        return $issuerKey === 'other'
            ? $issuerOther
            : self::ISSUER_OPTIONS[$issuerKey];
    }

    private function networkLabel(string $networkKey): string
    {
        return self::NETWORK_OPTIONS[$networkKey];
    }

    private function storedNetworkValue(string $networkKey): string
    {
        return match ($networkKey) {
            'mastercard', 'visa', 'jcb' => $networkKey,
            default => self::NETWORK_OPTIONS[$networkKey],
        };
    }

    private function parserKey(string $issuerKey): string
    {
        return match ($issuerKey) {
            'orico' => 'orico_csv_v1',
            'aeon' => 'aeon_csv_v1',
            'rakuten' => 'rakuten_csv_v1',
            'saison' => 'saison_csv_v1',
            default => 'generic_csv_v1',
        };
    }

    /**
     * @return array<int, string>
     */
    private function registeredPrivateCreditCardNames(): array
    {
        $businessUnit = $this->businessUnit;

        if (! $businessUnit instanceof BusinessUnit) {
            return [];
        }

        return $businessUnit->creditCards()
            ->where('ownership_type', CreditCard::OWNERSHIP_TYPE_PERSONAL)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (CreditCard $creditCard): string => $creditCard->name)
            ->values()
            ->all();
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
