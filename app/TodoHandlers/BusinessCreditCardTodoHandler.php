<?php

namespace App\TodoHandlers;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Contracts\TodoHandler;
use App\Models\CreditCard;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidationValidator;

class BusinessCreditCardTodoHandler implements TodoHandler
{
    use AuthorizesBusinessUnitAccess;

    public const TODO_TYPE = Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD;

    /**
     * @var array<string, string>
     */
    private const ISSUER_OPTIONS = [
        'orico' => 'Orico',
        'aeon' => 'イオンカード',
        'rakuten' => '楽天カード',
        'saison' => 'セゾンカード',
        'other' => 'その他',
    ];

    /**
     * @var array<string, string>
     */
    private const NETWORK_OPTIONS = [
        'mastercard' => 'Mastercard',
        'visa' => 'VISA',
        'jcb' => 'JCB',
        'other' => 'その他',
    ];

    public function todoType(): string
    {
        return static::TODO_TYPE;
    }

    public function inputSchema(Todo $todo): array
    {
        return [
            'credit_cards' => [
                'rules' => $this->validationRules()['credit_cards'],
                'label' => 'クレジットカード',
                'type' => 'array',
                'item_schema' => [
                    'issuer_key' => [
                        'rules' => $this->validationRules()['credit_cards.*.issuer_key'],
                        'label' => $this->labels()['credit_cards.*.issuer_key'],
                        'type' => 'text',
                        'options' => self::ISSUER_OPTIONS,
                    ],
                    'issuer_other' => [
                        'rules' => $this->validationRules()['credit_cards.*.issuer_other'],
                        'label' => $this->labels()['credit_cards.*.issuer_other'],
                        'type' => 'text',
                    ],
                    'network' => [
                        'rules' => $this->validationRules()['credit_cards.*.network'],
                        'label' => $this->labels()['credit_cards.*.network'],
                        'type' => 'text',
                        'options' => self::NETWORK_OPTIONS,
                    ],
                    'last_four' => [
                        'rules' => $this->validationRules()['credit_cards.*.last_four'],
                        'label' => $this->labels()['credit_cards.*.last_four'],
                        'type' => 'text',
                    ],
                ],
            ],
        ];
    }

    public function validate(Todo $todo, array $inputs): array
    {
        $inputs = $this->normalizeInputs($inputs);

        $validator = Validator::make(
            $inputs,
            $this->validationRules(),
            $this->messages(),
            $this->labels(),
        );

        $validator->after(function (ValidationValidator $validator) use ($todo, $inputs): void {
            $generatedNames = [];
            $todo->loadMissing('businessUnit.creditCards');

            foreach (($inputs['credit_cards'] ?? []) as $index => $creditCard) {
                $issuerKey = $creditCard['issuer_key'] ?? null;
                $issuerOther = trim((string) ($creditCard['issuer_other'] ?? ''));
                $networkKey = $creditCard['network'] ?? null;
                $lastFour = trim((string) ($creditCard['last_four'] ?? ''));

                if ($issuerKey === 'other' && $issuerOther === '') {
                    $validator->errors()->add("credit_cards.$index.issuer_other", 'カード会社名を入力してください。');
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
                    $validator->errors()->add("credit_cards.$index.last_four", '同じ管理名のカードがあります。下4桁を入力して区別してください。');

                    continue;
                }

                $generatedNames[] = $name;

                if ($todo->businessUnit !== null && $todo->businessUnit->creditCards->contains('name', $name)) {
                    $validator->errors()->add("credit_cards.$index.last_four", '同じ管理名のカードがすでに登録されています。');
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
                    'ownership_type' => $this->ownershipType(),
                    'parser_key' => $this->parserKey($issuerKey),
                    'is_active' => true,
                ];
            }, $validated['credit_cards']),
        ];
    }

    public function execute(Todo $todo, array $validatedInputs, User $actor): void
    {
        $this->authorizeBusinessUnitAccess($todo, $actor, 'この Todo を実行する権限がありません。');
        $todo->loadMissing('businessUnit');

        DB::transaction(function () use ($todo, $validatedInputs, $actor): void {
            foreach ($validatedInputs['credit_cards'] as $creditCard) {
                $todo->businessUnit->createCreditCard($creditCard, $actor);
            }

            $todo->markCompleted();
        });
    }

    /**
     * @return array<string, list<string|Rule>>
     */
    protected function validationRules(): array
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
    protected function labels(): array
    {
        return [
            'credit_cards' => 'クレジットカード',
            'credit_cards.*.issuer_key' => 'カード会社',
            'credit_cards.*.issuer_other' => 'その他のカード会社名',
            'credit_cards.*.network' => '国際ブランド',
            'credit_cards.*.last_four' => 'カード番号の下4桁',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'credit_cards.required' => 'クレジットカードを1件以上入力してください。',
            'credit_cards.array' => 'クレジットカードの入力形式が不正です。',
            'credit_cards.min' => 'クレジットカードを1件以上入力してください。',
            'credit_cards.*.issuer_key.required' => 'カード会社を選択してください。',
            'credit_cards.*.network.required' => '国際ブランドを選択してください。',
            'credit_cards.*.last_four.digits' => 'カード番号の下4桁は4桁の数字で入力してください。',
        ];
    }

    protected function buildCardName(string $issuerKey, string $issuerOther, string $networkKey, ?string $lastFour): string
    {
        $name = $this->issuerName($issuerKey, $issuerOther).' '.$this->networkLabel($networkKey);

        if ($lastFour !== null) {
            $name .= ' ('.$lastFour.')';
        }

        return $name;
    }

    protected function issuerName(string $issuerKey, string $issuerOther): string
    {
        return $issuerKey === 'other'
            ? $issuerOther
            : self::ISSUER_OPTIONS[$issuerKey];
    }

    protected function networkLabel(string $networkKey): string
    {
        return self::NETWORK_OPTIONS[$networkKey];
    }

    protected function storedNetworkValue(string $networkKey): string
    {
        return match ($networkKey) {
            'mastercard', 'visa', 'jcb' => $networkKey,
            default => self::NETWORK_OPTIONS[$networkKey],
        };
    }

    protected function parserKey(string $issuerKey): string
    {
        return match ($issuerKey) {
            'orico' => 'orico_csv_v1',
            'aeon' => 'aeon_csv_v1',
            'rakuten' => 'rakuten_csv_v1',
            'saison' => 'saison_csv_v1',
            default => 'generic_csv_v1',
        };
    }

    protected function ownershipType(): string
    {
        return CreditCard::OWNERSHIP_TYPE_BUSINESS;
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @return array<string, mixed>
     */
    protected function normalizeInputs(array $inputs): array
    {
        $inputs['credit_cards'] = array_map(function (mixed $creditCard): array {
            $creditCard = is_array($creditCard) ? $creditCard : [];

            $creditCard['issuer_other'] = trim((string) ($creditCard['issuer_other'] ?? ''));
            $creditCard['last_four'] = trim((string) ($creditCard['last_four'] ?? ''));

            return $creditCard;
        }, $inputs['credit_cards'] ?? []);

        return $inputs;
    }
}
