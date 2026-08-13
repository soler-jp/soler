<?php

use App\Models\SubAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * 事業主貸/事業主貸 と 事業主借/事業主借 (ui_label が「その他」) を、
     * 同一 Account 内の SubAccount 表示で常に最下段に沈めるため、sort_order を SORT_ORDER_LAST に固定する。
     *
     * @var list<string>
     */
    private const TARGET_ACCOUNT_NAMES = [
        '事業主貸',
        '事業主借',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::TARGET_ACCOUNT_NAMES as $accountName) {
                DB::table('sub_accounts')
                    ->whereIn('account_id', DB::table('accounts')->where('name', $accountName)->select('id'))
                    ->where('name', $accountName)
                    ->update(['sort_order' => SubAccount::SORT_ORDER_LAST]);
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
                    ->update(['sort_order' => SubAccount::SORT_ORDER_DEFAULT]);
            }
        });
    }
};
