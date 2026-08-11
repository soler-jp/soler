<?php

namespace App\TodoHandlers;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Contracts\TodoHandler;
use App\Models\Todo;
use App\Models\User;
use App\Services\PrivateCashRegistrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidationValidator;

class PrivateCashTodoHandler implements TodoHandler
{
    use AuthorizesBusinessUnitAccess;

    public const TODO_TYPE = Todo::TODO_TYPE_WIZARD_PRIVATE_CASH;

    protected const LABEL_REQUIRED_MESSAGE = '現金の名前を入力してください。';

    public function __construct(
        protected PrivateCashRegistrationService $privateCashRegistrationService,
    ) {}

    public function todoType(): string
    {
        return self::TODO_TYPE;
    }

    public function inputSchema(Todo $todo): array
    {
        return [
            'cash_accounts' => [
                'rules' => $this->validationRules()['cash_accounts'],
                'label' => 'プライベート現金',
                'type' => 'array',
                'item_schema' => [
                    'label' => [
                        'rules' => $this->validationRules()['cash_accounts.*.label'],
                        'label' => $this->labels()['cash_accounts.*.label'],
                        'type' => 'text',
                    ],
                ],
            ],
        ];
    }

    public function validate(Todo $todo, array $inputs): array
    {
        $validator = Validator::make(
            $inputs,
            $this->validationRules(),
            $this->messages(),
            $this->labels(),
        );

        $validator->after(function (ValidationValidator $validator) use ($inputs): void {
            foreach (($inputs['cash_accounts'] ?? []) as $index => $cashAccount) {
                if (! array_key_exists('label', $cashAccount)) {
                    continue;
                }

                $label = trim((string) $cashAccount['label']);

                if ($label === '') {
                    $validator->errors()->add("cash_accounts.$index.label", self::LABEL_REQUIRED_MESSAGE);
                }
            }
        });

        /** @var array{cash_accounts: array<int, array{label: string}>} $validated */
        $validated = $validator->validate();

        $validated['cash_accounts'] = array_map(
            fn (array $cashAccount): array => [
                'label' => trim($cashAccount['label']),
            ],
            $validated['cash_accounts'],
        );

        return $validated;
    }

    public function execute(Todo $todo, array $validatedInputs, User $actor): void
    {
        $this->authorizeBusinessUnitAccess($todo, $actor, 'この Todo を実行する権限がありません。');
        $todo->loadMissing('businessUnit');

        DB::transaction(function () use ($todo, $validatedInputs, $actor): void {
            $this->privateCashRegistrationService->register(
                $todo->businessUnit,
                $validatedInputs['cash_accounts'],
                $actor,
            );

            $todo->markCompleted();
        });
    }

    /**
     * @return array<string, list<string>>
     */
    protected function validationRules(): array
    {
        return [
            'cash_accounts' => ['required', 'array', 'min:1'],
            'cash_accounts.*.label' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function labels(): array
    {
        return [
            'cash_accounts' => 'プライベート現金',
            'cash_accounts.*.label' => '現金の名前',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'cash_accounts.*.label.required' => self::LABEL_REQUIRED_MESSAGE,
        ];
    }
}
