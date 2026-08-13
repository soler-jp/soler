<?php

use App\Models\SubAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * 親科目同名の SubAccount のうち、以下は UI で標準表示させたい:
     * - 事業主貸/事業主貸 (= 売上入金の「その他」)
     * - 売掛金/売掛金 (= 売上入金の「後日入金予定」)
     *
     * これまで receiptSelectableSubAccounts() の name-match escape 条項で
     * 表示できていたが、その条項を撤廃したため visibility を STANDARD に揃える。
     *
     * @var list<string>
     */
    private const TARGET_ACCOUNT_NAMES = [
        '事業主貸',
        '売掛金',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::TARGET_ACCOUNT_NAMES as $accountName) {
                DB::table('sub_accounts')
                    ->whereIn('account_id', DB::table('accounts')->where('name', $accountName)->select('id'))
                    ->where('name', $accountName)
                    ->update(['visibility' => SubAccount::VISIBILITY_STANDARD]);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (self::TARGET_ACCOUNT_NAMES as $accountName) {
                DB::table('sub_accounts')
                    ->whereIn('account_id', DB::table('accounts')->where('name', $accountName)->select('id'))
                    ->where('name', $accountName)
                    ->update(['visibility' => SubAccount::VISIBILITY_EXPANDED]);
            }
        });
    }
};
