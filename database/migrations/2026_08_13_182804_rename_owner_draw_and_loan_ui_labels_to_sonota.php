<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * 事業主貸 / 事業主借 の親科目同名 SubAccount の ui_label を
     * 取引入力フォーム上のコンテキストに合わせて「その他」に統一する。
     *
     * @var array<string, array{new:string, old:string}>
     */
    private const RELABEL_MAP = [
        '事業主貸' => ['new' => 'その他', 'old' => '個人の財布に入金'],
        '事業主借' => ['new' => 'その他', 'old' => '個人の財布・個人のクレジットカードで支払い'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::RELABEL_MAP as $accountName => $labels) {
                DB::table('sub_accounts')
                    ->whereIn('account_id', DB::table('accounts')->where('name', $accountName)->select('id'))
                    ->where('name', $accountName)
                    ->update(['ui_label' => $labels['new']]);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (self::RELABEL_MAP as $accountName => $labels) {
                DB::table('sub_accounts')
                    ->whereIn('account_id', DB::table('accounts')->where('name', $accountName)->select('id'))
                    ->where('name', $accountName)
                    ->update(['ui_label' => $labels['old']]);
            }
        });
    }
};
