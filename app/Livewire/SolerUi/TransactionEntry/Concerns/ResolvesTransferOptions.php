<?php

namespace App\Livewire\SolerUi\TransactionEntry\Concerns;

use Illuminate\Support\Collection;

/**
 * Transfer 系フォーム(Standard / Edit)で共通する、
 * `{sub_account_id, label, display_name}` 形式の選択肢 Collection に対する
 * 参照ヘルパを提供する trait。
 */
trait ResolvesTransferOptions
{
    /**
     * @param  Collection<int, array{sub_account_id:int,label:string,display_name:string}>  $options
     */
    protected function findOptionDisplayName(Collection $options, ?int $subAccountId): ?string
    {
        if ($subAccountId === null) {
            return null;
        }

        return $options
            ->first(fn (array $option): bool => $option['sub_account_id'] === $subAccountId)['display_name'] ?? null;
    }

    /**
     * @param  Collection<int, array{sub_account_id:int,label:string,display_name:string}>  $options
     */
    protected function isAllowedSubAccountId(Collection $options, ?int $subAccountId): bool
    {
        if ($subAccountId === null) {
            return false;
        }

        return $options->contains(fn (array $option): bool => $option['sub_account_id'] === $subAccountId);
    }
}
