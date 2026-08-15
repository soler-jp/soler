<?php

namespace App\Services;

use App\Concerns\SkipActorGuard;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use App\Models\JournalEntry;

#[SkipActorGuard('read-only な翌期繰越データ計算。呼び出し側の FiscalYearRollover で actor をガードする。')]
class FiscalYearRolloverDataCalculator
{
    /**
     * 翌期繰越に必要なデータを返す。
     *
     * 貸借対照表科目の期末残高と当期所得から、翌期の期首仕訳と元入金の
     * 調整額を返す。期首仕訳は「固定資産以外 (general)」と「固定資産
     * (fixed_asset)」の 2 系統に分けて返す。固定資産分は資産一つずつを
     * 独立した debit 行として返す (同一 sub_account に複数資産がぶら下がる)。
     * capital_entry は general 側の元入金差額のみを表し、fixed_asset 側の
     * 元入金 credit は登録側 (DepreciationService) が自前で組み立てる。
     *
     * @return array{
     *     next_year: int,
     *     general_opening_entries: array<int, array{account_name: string, sub_account_name: string, amount: int, type: 'debit'|'credit'}>,
     *     fixed_asset_opening_entries: array<int, array{fixed_asset_id: int, account_name: string, sub_account_name: string, amount: int}>,
     *     capital_entry: array{account_name: string, sub_account_name: string, amount: int, type: 'debit'|'credit'},
     *     current_profit: int
     * }
     */
    public function calculate(FiscalYear $fiscalYear): array
    {
        $balanceSummary = $fiscalYear->calculateBalanceSummary();
        $summary = $fiscalYear->calculateSummary();
        $currentProfit = (int) $summary['actual']['profit'];
        $nextYear = $fiscalYear->year + 1;

        $fixedAssetEntries = $this->buildFixedAssetOpeningEntries($fiscalYear, $nextYear);
        $fixedAssetSubAccountIds = $this->collectFixedAssetSubAccountIds($fiscalYear);
        $fixedAssetDebitTotal = array_sum(array_column($fixedAssetEntries, 'amount'));

        return [
            'next_year' => $nextYear,
            'general_opening_entries' => $this->buildGeneralOpeningEntries($balanceSummary, $fixedAssetSubAccountIds),
            'fixed_asset_opening_entries' => $fixedAssetEntries,
            'capital_entry' => $this->buildCapitalEntry($balanceSummary, $currentProfit, $fixedAssetDebitTotal),
            'current_profit' => $currentProfit,
        ];
    }

    /**
     * 固定資産以外の資産・負債科目のみを期首仕訳として返す。
     * 固定資産 sub_account は fixed_asset_opening_entries 側に切り出すのでここから除外する。
     *
     * @param  array{
     *     asset: array{total_balance: int, accounts: array<int, array{account_id: int, account_name: string, balance: int, sub_accounts: array<int, array{sub_account_id: int, sub_account_name: string, balance: int}>}>},
     *     liability: array{total_balance: int, accounts: array<int, array{account_id: int, account_name: string, balance: int, sub_accounts: array<int, array{sub_account_id: int, sub_account_name: string, balance: int}>}>},
     *     equity: array{total_balance: int, accounts: array<int, array{account_id: int, account_name: string, balance: int, sub_accounts: array<int, array{sub_account_id: int, sub_account_name: string, balance: int}>}>}
     * }  $balanceSummary
     * @param  array<int, true>  $fixedAssetSubAccountIds
     * @return array<int, array{account_name: string, sub_account_name: string, amount: int, type: 'debit'|'credit'}>
     */
    protected function buildGeneralOpeningEntries(array $balanceSummary, array $fixedAssetSubAccountIds): array
    {
        $openingEntries = [];

        foreach ([Account::TYPE_ASSET, Account::TYPE_LIABILITY] as $accountType) {
            foreach ($balanceSummary[$accountType]['accounts'] as $account) {
                foreach ($account['sub_accounts'] as $subAccount) {
                    if (isset($fixedAssetSubAccountIds[(int) $subAccount['sub_account_id']])) {
                        continue;
                    }

                    $balance = (int) $subAccount['balance'];

                    if ($balance === 0) {
                        continue;
                    }

                    $openingEntries[] = [
                        'account_name' => $account['account_name'],
                        'sub_account_name' => $subAccount['sub_account_name'],
                        'amount' => abs($balance),
                        'type' => $this->balanceTypeToJournalEntryType($accountType, $balance),
                    ];
                }
            }
        }

        return $openingEntries;
    }

    /**
     * 固定資産の翌年期首簿価を資産一つずつの debit 行として返す。
     * 期首簿価が 0 以下 (償却完了 / 除却済み) の資産や、翌年度以降に取得予定
     * (= 締めた年度末の帳簿にまだ載っていない) の資産は除外する。
     *
     * @return array<int, array{fixed_asset_id: int, account_name: string, sub_account_name: string, amount: int}>
     */
    protected function buildFixedAssetOpeningEntries(FiscalYear $fiscalYear, int $nextYear): array
    {
        $entries = [];
        $service = app(DepreciationService::class);
        $nextYearStart = "$nextYear-01-01";

        $fixedAssets = $fiscalYear->businessUnit->fixedAssets()
            ->with('account')
            ->orderBy('acquisition_date')
            ->orderBy('id')
            ->get();

        foreach ($fixedAssets as $asset) {
            $acquisitionDate = $asset->acquisition_date;

            // 未来取得の資産 (取得日が翌年度以降) は、締めた年度末の帳簿に載っていない。
            // rollover では触らず、取得年度で通常フローに任せる。
            if ($acquisitionDate === null || ! $acquisitionDate->lt($nextYearStart)) {
                continue;
            }

            $openingBalance = $this->openingBalanceForYear($service, $asset, $nextYear);

            if ($openingBalance <= 0) {
                continue;
            }

            $accountName = $asset->account->name;

            $entries[] = [
                'fixed_asset_id' => (int) $asset->id,
                'account_name' => $accountName,
                'sub_account_name' => $accountName,
                'amount' => $openingBalance,
            ];
        }

        return $entries;
    }

    private function openingBalanceForYear(DepreciationService $service, FixedAsset $asset, int $year): int
    {
        $schedule = $service->calculateDepreciationScheduleUntilFullyDepreciated($asset);

        if (array_key_exists($year, $schedule)) {
            return (int) $schedule[$year]['opening_balance'];
        }

        return (int) ($schedule[$year - 1]['ending_balance'] ?? 0);
    }

    /**
     * @return array<int, true> sub_account_id をキーにした集合
     */
    private function collectFixedAssetSubAccountIds(FiscalYear $fiscalYear): array
    {
        $businessUnit = $fiscalYear->businessUnit;
        $fixedAssets = $businessUnit->fixedAssets()->with('account')->get();
        $ids = [];

        foreach ($fixedAssets as $asset) {
            $accountName = $asset->account->name;
            $subAccount = $businessUnit->getSubAccountByName($accountName, $accountName);

            if ($subAccount === null) {
                continue;
            }

            $ids[(int) $subAccount->id] = true;
        }

        return $ids;
    }

    /**
     * @param  array{
     *     asset: array{total_balance: int, accounts: array<int, array{account_id: int, account_name: string, balance: int, sub_accounts: array<int, array{sub_account_id: int, sub_account_name: string, balance: int}>}>},
     *     liability: array{total_balance: int, accounts: array<int, array{account_id: int, account_name: string, balance: int, sub_accounts: array<int, array{sub_account_id: int, sub_account_name: string, balance: int}>}>},
     *     equity: array{total_balance: int, accounts: array<int, array{account_id: int, account_name: string, balance: int, sub_accounts: array<int, array{sub_account_id: int, sub_account_name: string, balance: int}>}>}
     * }  $balanceSummary
     * @return array{account_name: string, sub_account_name: string, amount: int, type: 'debit'|'credit'}
     */
    protected function buildCapitalEntry(array $balanceSummary, int $currentProfit, int $fixedAssetDebitTotal): array
    {
        // 分離前の元入金 credit 額 = equity + current_profit
        // 固定資産分の debit を切り出す分、general 側の元入金 credit を同額減らす。
        $capitalBalance = (int) $balanceSummary[Account::TYPE_EQUITY]['total_balance'] + $currentProfit - $fixedAssetDebitTotal;

        return [
            'account_name' => '元入金',
            'sub_account_name' => '元入金',
            'amount' => abs($capitalBalance),
            'type' => $capitalBalance >= 0 ? JournalEntry::TYPE_CREDIT : JournalEntry::TYPE_DEBIT,
        ];
    }

    /**
     * @return 'debit'|'credit'
     */
    protected function balanceTypeToJournalEntryType(string $accountType, int $balance): string
    {
        $isDebitBalance = match ($accountType) {
            Account::TYPE_ASSET => $balance >= 0,
            Account::TYPE_LIABILITY => $balance < 0,
            default => $balance >= 0,
        };

        return $isDebitBalance ? JournalEntry::TYPE_DEBIT : JournalEntry::TYPE_CREDIT;
    }
}
