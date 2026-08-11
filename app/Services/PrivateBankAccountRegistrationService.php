<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\User;
use DomainException;

class PrivateBankAccountRegistrationService
{
    use AuthorizesBusinessUnitAccess;

    public function __construct(
        protected BankAccountCreator $bankAccountCreator,
    ) {}

    /**
     * @param  array<int, array{label: string}>  $bankAccounts
     * @return array<int, BankAccount>
     */
    public function register(
        BusinessUnit $businessUnit,
        array $bankAccounts,
        ?User $actor,
    ): array {
        $this->authorizeBusinessUnitAccess($businessUnit, $actor, 'この事業体にプライベート口座を登録する権限がありません。');
        assert($actor instanceof User);

        $normalizedBankAccounts = $this->normalizeBankAccounts($bankAccounts);

        if ($normalizedBankAccounts === []) {
            throw new DomainException('銀行口座を1件以上入力してください。');
        }

        $labels = array_column($normalizedBankAccounts, 'label');

        if ($businessUnit->bankAccounts()
            ->where('ownership_type', BankAccount::OWNERSHIP_TYPE_PERSONAL)
            ->whereIn('name', $labels)
            ->exists()) {
            throw new DomainException('同名の銀行口座はすでに登録されています。');
        }

        return array_map(
            fn (array $bankEntry): BankAccount => $this->bankAccountCreator->create(
                $businessUnit,
                $bankEntry['label'],
                null,
                null,
                $actor,
                BankAccount::OWNERSHIP_TYPE_PERSONAL,
            ),
            $normalizedBankAccounts,
        );
    }

    /**
     * @param  array<int, mixed>  $bankAccounts
     * @return array<int, array{label: string}>
     */
    protected function normalizeBankAccounts(array $bankAccounts): array
    {
        $normalizedBankAccounts = [];

        foreach ($bankAccounts as $bankAccount) {
            if (! is_array($bankAccount)) {
                throw new DomainException('銀行口座の入力形式が不正です。');
            }

            $label = trim((string) ($bankAccount['label'] ?? ''));

            if ($label === '') {
                throw new DomainException('銀行名を入力してください。');
            }

            $normalizedBankAccounts[] = [
                'label' => $label,
            ];
        }

        if (count(array_unique(array_column($normalizedBankAccounts, 'label'))) !== count($normalizedBankAccounts)) {
            throw new DomainException('同名の銀行口座は同時に登録できません。');
        }

        return $normalizedBankAccounts;
    }
}
