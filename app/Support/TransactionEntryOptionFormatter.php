<?php

namespace App\Support;

use App\Models\Account;
use App\Models\SubAccount;
use Illuminate\Support\Collection;

class TransactionEntryOptionFormatter
{
    /**
     * 振替の「移動元」選択肢。表示ラベルは displayName に「から」を足すだけの一律ルール。
     *
     * @return Collection<int, array{sub_account_id:int,label:string,display_name:string}>
     */
    public function transferFromOptions(Collection $subAccounts): Collection
    {
        return $this->transferOptions($subAccounts, 'から');
    }

    /**
     * 振替の「移動先」選択肢。表示ラベルは displayName に「へ」を足すだけの一律ルール。
     *
     * @return Collection<int, array{sub_account_id:int,label:string,display_name:string}>
     */
    public function transferToOptions(Collection $subAccounts): Collection
    {
        return $this->transferOptions($subAccounts, 'へ');
    }

    /**
     * @return Collection<int, array{sub_account_id:int,label:string,display_name:string}>
     */
    protected function transferOptions(Collection $subAccounts, string $suffix): Collection
    {
        return $subAccounts
            ->map(function (SubAccount $subAccount) use ($suffix): array {
                $displayName = $subAccount->displayName();

                return [
                    'sub_account_id' => $subAccount->id,
                    'label' => $displayName.$suffix,
                    'display_name' => $displayName,
                ];
            })
            ->values();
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
}
