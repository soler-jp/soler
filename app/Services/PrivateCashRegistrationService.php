<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BusinessUnit;
use App\Models\SubAccount;
use App\Models\User;
use DomainException;

class PrivateCashRegistrationService
{
    use AuthorizesBusinessUnitAccess;

    /**
     * @param  array<int, array{label: string}>  $cashAccounts
     * @return array<int, SubAccount>
     */
    public function register(
        BusinessUnit $businessUnit,
        array $cashAccounts,
        ?User $actor,
    ): array {
        $this->authorizeBusinessUnitAccess($businessUnit, $actor, 'この事業体にプライベート現金を登録する権限がありません。');
        assert($actor instanceof User);

        $normalizedCashAccounts = $this->normalizeCashAccounts($cashAccounts);

        if ($normalizedCashAccounts === []) {
            throw new DomainException('現金の名前を1件以上入力してください。');
        }

        $ownerLoanAccount = $businessUnit->getAccountByName('事業主借');

        if ($ownerLoanAccount === null) {
            throw new DomainException('プライベート現金の登録先となる勘定科目「事業主借」が存在しません。');
        }

        $labels = array_column($normalizedCashAccounts, 'label');

        if ($ownerLoanAccount->subAccounts()
            ->whereIn('name', $labels)
            ->exists()) {
            throw new DomainException('同名のプライベート現金はすでに登録されています。');
        }

        return array_map(
            fn (array $cashAccount): SubAccount => $ownerLoanAccount->addCustomSubAccount($cashAccount['label'], $actor),
            $normalizedCashAccounts,
        );
    }

    /**
     * @param  array<int, mixed>  $cashAccounts
     * @return array<int, array{label: string}>
     */
    protected function normalizeCashAccounts(array $cashAccounts): array
    {
        $normalizedCashAccounts = [];

        foreach ($cashAccounts as $cashAccount) {
            if (! is_array($cashAccount)) {
                throw new DomainException('プライベート現金の入力形式が不正です。');
            }

            $label = trim((string) ($cashAccount['label'] ?? ''));

            if ($label === '') {
                throw new DomainException('現金の名前を入力してください。');
            }

            $normalizedCashAccounts[] = [
                'label' => $label,
            ];
        }

        if (count(array_unique(array_column($normalizedCashAccounts, 'label'))) !== count($normalizedCashAccounts)) {
            throw new DomainException('同名のプライベート現金は同時に登録できません。');
        }

        return $normalizedCashAccounts;
    }
}
