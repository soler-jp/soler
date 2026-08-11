<?php

namespace App\Support;

use App\Models\Account;
use App\Models\SubAccount;
use Illuminate\Support\Collection;

class TransactionEntryOptionFormatter
{
    /**
     * @return Collection<int, array{sub_account_id:int,label:string}>
     */
    public function transferFromOptions(Collection $subAccounts): Collection
    {
        return $this->subAccountsToOptions(
            $subAccounts,
            fn (SubAccount $subAccount): string => match ($subAccount->account?->name) {
                '事業主借' => '個人の財布から',
                default => $subAccount->displayName(),
            },
        );
    }

    /**
     * @return Collection<int, array{sub_account_id:int,label:string}>
     */
    public function transferToOptions(Collection $subAccounts): Collection
    {
        return $this->subAccountsToOptions(
            $subAccounts,
            fn (SubAccount $subAccount): string => match ($subAccount->account?->name) {
                '事業主貸' => '個人の財布へ',
                default => $subAccount->displayName(),
            },
        );
    }

    /**
     * @return Collection<int, array{
     *     account_id:int,
     *     account_name:string,
     *     sub_account_id:int,
     *     sub_account_display_name:string,
     *     example:?string,
     *     caution:?string,
     *     sort_order:int
     * }>
     */
    public function expensePickerRows(Collection $accounts): Collection
    {
        return $accounts
            ->map(function (Account $account): array {
                /** @var SubAccount $primary */
                $primary = $account->subAccounts->first();

                return [
                    'account_id' => $account->id,
                    'account_name' => $account->name,
                    'sub_account_id' => $primary->id,
                    'sub_account_display_name' => $primary->displayName(),
                    'example' => $account->example,
                    'caution' => $account->caution,
                    'sort_order' => (int) $primary->sort_order,
                ];
            })
            ->sortBy(fn (array $row) => [$row['sort_order'], $row['sub_account_id']])
            ->values();
    }

    /**
     * @param  callable(SubAccount): string  $labelResolver
     * @return Collection<int, array{sub_account_id:int,label:string}>
     */
    protected function subAccountsToOptions(Collection $subAccounts, callable $labelResolver): Collection
    {
        return $subAccounts
            ->map(fn (SubAccount $subAccount): array => [
                'sub_account_id' => $subAccount->id,
                'label' => $labelResolver($subAccount),
            ])
            ->values();
    }
}
