<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\SubAccount;
use App\Models\User;
use DomainException;

class BankAccountCreator
{
    use AuthorizesBusinessUnitAccess;

    public function create(
        BusinessUnit $businessUnit,
        string $name,
        ?string $displayName,
        ?int $sortOrder,
        ?User $actor,
    ): BankAccount {
        $this->authorizeBusinessUnitAccess($businessUnit, $actor, 'この事業体に銀行口座を登録する権限がありません。');
        assert($actor instanceof User);

        $normalizedName = trim($name);

        if ($normalizedName === '') {
            throw new DomainException('銀行名を入力してください。');
        }

        $normalizedDisplayName = is_string($displayName) && trim($displayName) !== ''
            ? trim($displayName)
            : null;

        $existingBankAccount = $businessUnit->bankAccounts()
            ->where('name', $normalizedName)
            ->first();

        if ($existingBankAccount instanceof BankAccount) {
            $existingBankAccount->loadMissing('subAccount.account');
            $this->assertDepositSubAccount($existingBankAccount->subAccount);

            return $existingBankAccount;
        }

        $depositAccount = $businessUnit->getAccountByName('その他の預金');

        if ($depositAccount === null) {
            throw new DomainException('銀行口座の登録先となる勘定科目「その他の預金」が存在しません。');
        }

        $subAccount = $depositAccount->subAccounts()
            ->where('name', $normalizedName)
            ->first();

        if (! $subAccount instanceof SubAccount) {
            $subAccount = $depositAccount->addCustomSubAccount($normalizedName, $actor);
        }

        $this->assertDepositSubAccount($subAccount);

        return BankAccount::create([
            'business_unit_id' => $businessUnit->id,
            'sub_account_id' => $subAccount->id,
            'name' => $normalizedName,
            'display_name' => $normalizedDisplayName,
            'sort_order' => $sortOrder ?? $this->nextSortOrder($businessUnit),
            'is_active' => true,
        ]);
    }

    protected function assertDepositSubAccount(SubAccount $subAccount): void
    {
        $subAccount->loadMissing('account');

        if ($subAccount->account?->name !== 'その他の預金') {
            throw new DomainException('銀行口座に紐づける補助科目は「その他の預金」配下である必要があります。');
        }
    }

    protected function nextSortOrder(BusinessUnit $businessUnit): int
    {
        $currentMax = $businessUnit->bankAccounts()->max('sort_order');

        if (! is_int($currentMax)) {
            return 1000;
        }

        return $currentMax + 10;
    }
}
