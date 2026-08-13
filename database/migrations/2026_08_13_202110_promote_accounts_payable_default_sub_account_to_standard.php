<?php

use App\Models\SubAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * 買掛金/買掛金 (= 支払入力の「後日支払い予定」) を UI で標準表示させたい。
     * paymentAccounts() が visibility=STANDARD の SubAccount のみを返すように締めたのに合わせ、
     * 既存レコードを昇格しておく。
     *
     * @var list<string>
     */
    private const TARGET_ACCOUNT_NAMES = [
        '買掛金',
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
