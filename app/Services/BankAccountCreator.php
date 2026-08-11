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
        string $ownershipType = BankAccount::OWNERSHIP_TYPE_BUSINESS,
    ): BankAccount {
        $this->authorizeBusinessUnitAccess($businessUnit, $actor, 'この事業体に銀行口座を登録する権限がありません。');
        assert($actor instanceof User);

        if (! in_array($ownershipType, BankAccount::OWNERSHIP_TYPES, true)) {
            throw new DomainException('銀行口座の種別が不正です。');
        }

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
            $this->assertMappedSubAccount($existingBankAccount->subAccount, $ownershipType);

            return $existingBankAccount;
        }

        $parentAccount = $businessUnit->getAccountByName(
            $ownershipType === BankAccount::OWNERSHIP_TYPE_PERSONAL ? '事業主借' : 'その他の預金'
        );

        if ($parentAccount === null) {
            throw new DomainException(match ($ownershipType) {
                BankAccount::OWNERSHIP_TYPE_PERSONAL => '銀行口座の登録先となる勘定科目「事業主借」が存在しません。',
                default => '銀行口座の登録先となる勘定科目「その他の預金」が存在しません。',
            });
        }

        $subAccount = $parentAccount->subAccounts()
            ->where('name', $normalizedName)
            ->first();

        if (! $subAccount instanceof SubAccount) {
            $subAccount = $parentAccount->addCustomSubAccount($normalizedName, $actor);
        }

        $this->assertMappedSubAccount($subAccount, $ownershipType);

        return BankAccount::create([
            'business_unit_id' => $businessUnit->id,
            'sub_account_id' => $subAccount->id,
            'name' => $normalizedName,
            'ownership_type' => $ownershipType,
            'display_name' => $normalizedDisplayName,
            'sort_order' => $sortOrder ?? $this->nextSortOrder($businessUnit),
            'is_active' => true,
        ]);
    }

    protected function assertMappedSubAccount(SubAccount $subAccount, string $ownershipType): void
    {
        $subAccount->loadMissing('account');

        $expectedAccountName = $ownershipType === BankAccount::OWNERSHIP_TYPE_PERSONAL
            ? '事業主借'
            : 'その他の預金';

        if ($subAccount->account?->name !== $expectedAccountName) {
            throw new DomainException(match ($ownershipType) {
                BankAccount::OWNERSHIP_TYPE_PERSONAL => 'プライベート口座に紐づける補助科目は「事業主借」配下である必要があります。',
                default => '銀行口座に紐づける補助科目は「その他の預金」配下である必要があります。',
            });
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
