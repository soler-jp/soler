<?php

namespace App\Livewire\Counterparties;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\Todo;
use App\Models\User;
use App\Services\TodoService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidationValidator;
use Livewire\Component;
use LogicException;

class Form extends Component
{
    use AuthorizesBusinessUnitAccess;

    public ?Todo $todo = null;

    public ?BusinessUnit $businessUnit = null;

    public bool $singleMode = false;

    /**
     * @var array<string, mixed>
     */
    public array $inputs = [];

    public ?string $noticeMessage = null;

    public ?string $errorMessage = null;

    public function mount(?Todo $todo = null, ?BusinessUnit $businessUnit = null, bool $singleMode = false): void
    {
        $this->todo = $todo;
        $this->businessUnit = $businessUnit;
        $this->singleMode = $singleMode;

        if ($this->todo instanceof Todo) {
            $this->todo->loadMissing('businessUnit');
            $this->businessUnit = $this->todo->businessUnit;
        }

        if (! $this->businessUnit instanceof BusinessUnit) {
            $this->businessUnit = $this->currentUser()->selectedBusinessUnitOrFail();
        }

        $this->authorizeBusinessUnitAccess(
            $this->businessUnit,
            $this->currentUser(),
            $this->todo instanceof Todo
                ? 'この Todo に紐づく事業体の取引先を参照する権限がありません。'
                : 'この事業体の取引先を参照する権限がありません。'
        );

        $this->inputs = $this->defaultInputs();
    }

    public function addItem(string $field): void
    {
        if (! $this->isTodoMode() && $this->singleMode) {
            return;
        }

        if ($field !== 'counterparties') {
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
        if (! $this->isTodoMode() && $this->singleMode) {
            return;
        }

        $items = $this->inputs[$field] ?? null;

        if (! is_array($items) || ! array_key_exists($index, $items)) {
            return;
        }

        unset($items[$index]);
        $this->inputs[$field] = array_values($items);
    }

    public function submit(TodoService $todoService): mixed
    {
        $this->resetMessages();
        $this->resetErrorBag();

        try {
            $validatedInputs = $this->validateAndNormalizeInputs();

            DB::transaction(function () use ($validatedInputs, $todoService): void {
                $businessUnit = $this->requireBusinessUnit();
                $actor = $this->currentUser();

                foreach ($validatedInputs['counterparties'] as $counterparty) {
                    $businessUnit->createCounterparty($counterparty, $actor);
                }

                if ($this->todo instanceof Todo) {
                    $todoService->complete($this->todo, $actor);
                }
            });

            if ($this->todo instanceof Todo) {
                session()->flash('message', __('setup_todos.common.todo_completed_flash'));

                return $this->redirect(route('dashboard'));
            }

            $this->inputs = $this->defaultInputs();
            $this->noticeMessage = __('counterparties.notices.created');
        } catch (ValidationException $exception) {
            $this->mapValidationErrors($exception);

            return null;
        } catch (AuthorizationException|DomainException $exception) {
            $this->errorMessage = $exception->getMessage();

            return null;
        }

        return null;
    }

    public function render(): View
    {
        return view('livewire.counterparties.form', [
            'isTodoMode' => $this->isTodoMode(),
        ]);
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

    /**
     * @return array<string, mixed>
     */
    protected function defaultInputs(): array
    {
        return [
            'counterparties' => [$this->defaultItemInputs()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultItemInputs(): array
    {
        return [
            'name' => '',
            'registration_number' => '',
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN,
            'notes' => '',
        ];
    }

    protected function currentUser(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new LogicException('Counterparties\\Form は認証済みユーザーからのみ利用できます。');
        }

        return $user;
    }

    protected function requireBusinessUnit(): BusinessUnit
    {
        if (! $this->businessUnit instanceof BusinessUnit) {
            throw new LogicException('Counterparties\\Form は事業体コンテキストが必要です。');
        }

        return $this->businessUnit;
    }

    protected function isTodoMode(): bool
    {
        return $this->todo instanceof Todo;
    }

    /**
     * @return array{counterparties: array<int, array{name: string, registration_number: ?string, qualification_status: string, notes: ?string}>}
     */
    protected function validateAndNormalizeInputs(): array
    {
        $counterparties = $this->inputs['counterparties'] ?? [];
        $normalizedCounterparties = [];
        $invalidRegistrationNumberIndexes = [];

        foreach ($counterparties as $index => $counterparty) {
            if (! is_array($counterparty)) {
                $invalidRegistrationNumberIndexes[] = $index;
                $normalizedCounterparties[$index] = [
                    'name' => '',
                    'registration_number' => null,
                    'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN,
                    'notes' => null,
                ];

                continue;
            }

            $name = trim((string) ($counterparty['name'] ?? ''));
            $rawRegistrationNumber = trim((string) ($counterparty['registration_number'] ?? ''));
            $registrationNumber = null;

            if ($rawRegistrationNumber !== '') {
                $registrationNumber = Counterparty::normalizeRegistrationNumber($rawRegistrationNumber);

                if ($registrationNumber === null) {
                    $invalidRegistrationNumberIndexes[] = $index;
                }
            }

            $normalizedCounterparties[$index] = [
                'name' => $name,
                'registration_number' => $registrationNumber,
                'qualification_status' => is_string($counterparty['qualification_status'] ?? null)
                    ? $counterparty['qualification_status']
                    : Counterparty::QUALIFICATION_STATUS_UNKNOWN,
                'notes' => $this->normalizeOptionalString($counterparty['notes'] ?? null),
            ];
        }

        $validator = Validator::make(
            ['counterparties' => $normalizedCounterparties],
            $this->validationRules(),
            $this->validationMessages(),
            $this->validationAttributes(),
        );

        $validator->after(function (ValidationValidator $validator) use ($invalidRegistrationNumberIndexes): void {
            foreach ($invalidRegistrationNumberIndexes as $index) {
                $validator->errors()->add(
                    "counterparties.$index.registration_number",
                    __('counterparties.validation.registration_number_invalid'),
                );
            }

            $seenNames = [];

            foreach (($this->inputs['counterparties'] ?? []) as $index => $counterparty) {
                if (! is_array($counterparty)) {
                    continue;
                }

                $name = trim((string) ($counterparty['name'] ?? ''));

                if ($name === '') {
                    continue;
                }

                if (in_array($name, $seenNames, true)) {
                    $validator->errors()->add(
                        "counterparties.$index.name",
                        __('counterparties.validation.name_duplicated_in_input'),
                    );
                }

                $seenNames[] = $name;
            }
        });

        /** @var array{counterparties: array<int, array{name: string, registration_number: ?string, qualification_status: string, notes: ?string}>} $validated */
        $validated = $validator->validate();

        return [
            'counterparties' => array_values($validated['counterparties']),
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    protected function validationRules(): array
    {
        return [
            'counterparties' => ['required', 'array', 'min:1'],
            'counterparties.*.name' => ['required', 'string', 'max:255'],
            'counterparties.*.registration_number' => ['nullable', 'string', 'max:20'],
            'counterparties.*.qualification_status' => ['required', 'string', 'in:'.implode(',', Counterparty::QUALIFICATION_STATUSES)],
            'counterparties.*.notes' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationMessages(): array
    {
        return [
            'counterparties.required' => __('counterparties.validation.counterparties_required'),
            'counterparties.min' => __('counterparties.validation.counterparties_required'),
            'counterparties.*.name.required' => __('counterparties.validation.name_required'),
            'counterparties.*.registration_number.max' => __('counterparties.validation.registration_number_max'),
            'counterparties.*.qualification_status.required' => __('counterparties.validation.qualification_status_required'),
            'counterparties.*.qualification_status.in' => __('counterparties.validation.qualification_status_invalid'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'counterparties' => __('counterparties.fields.counterparty'),
            'counterparties.*.name' => __('counterparties.fields.name'),
            'counterparties.*.registration_number' => __('counterparties.fields.registration_number'),
            'counterparties.*.qualification_status' => __('counterparties.fields.qualification_status'),
            'counterparties.*.notes' => __('counterparties.fields.notes'),
        ];
    }

    protected function resetMessages(): void
    {
        $this->noticeMessage = null;
        $this->errorMessage = null;
    }

    protected function mapValidationErrors(ValidationException $exception): void
    {
        $this->resetErrorBag();

        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('inputs.'.$field, $message);
            }
        }
    }

    protected function normalizeOptionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }
}
