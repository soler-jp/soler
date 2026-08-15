<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('depreciation_entries', function (Blueprint $table) {
            $table->foreignId('opening_transaction_id')
                ->nullable()
                ->after('transaction_id')
                ->constrained('transactions')
                ->nullOnDelete()
                ->comment('この年度で資産の期首金額を計上した期首仕訳。年度ごとに独立。');
        });

        // 既存の fixed_assets.initial_opening_transaction_id を対応する年度の
        // DepreciationEntry.opening_transaction_id へ転記。
        DB::table('fixed_assets')
            ->whereNotNull('initial_opening_transaction_id')
            ->orderBy('id')
            ->each(function (object $asset): void {
                $transaction = DB::table('transactions')
                    ->where('id', $asset->initial_opening_transaction_id)
                    ->first();

                if ($transaction === null) {
                    return;
                }

                DB::table('depreciation_entries')
                    ->where('fixed_asset_id', $asset->id)
                    ->where('fiscal_year_id', $transaction->fiscal_year_id)
                    ->update(['opening_transaction_id' => $asset->initial_opening_transaction_id]);
            });

        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropForeign(['initial_opening_transaction_id']);
            $table->dropColumn('initial_opening_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->foreignId('initial_opening_transaction_id')
                ->nullable()
                ->after('depreciation_method')
                ->constrained('transactions')
                ->nullOnDelete()
                ->comment('過年度取得の資産を初めて登録した年度に作成した期首振替仕訳。1資産:1本');
        });

        // 各資産について、DepreciationEntry.opening_transaction_id のうち最初期のものを FixedAsset に書き戻す。
        DB::table('depreciation_entries')
            ->whereNotNull('opening_transaction_id')
            ->join('fiscal_years', 'depreciation_entries.fiscal_year_id', '=', 'fiscal_years.id')
            ->orderBy('fiscal_years.year')
            ->orderBy('depreciation_entries.id')
            ->get(['depreciation_entries.fixed_asset_id', 'depreciation_entries.opening_transaction_id'])
            ->groupBy('fixed_asset_id')
            ->each(function ($rows, int $fixedAssetId): void {
                $first = $rows->first();
                DB::table('fixed_assets')
                    ->where('id', $fixedAssetId)
                    ->update(['initial_opening_transaction_id' => $first->opening_transaction_id]);
            });

        Schema::table('depreciation_entries', function (Blueprint $table) {
            $table->dropForeign(['opening_transaction_id']);
            $table->dropColumn('opening_transaction_id');
        });
    }
};
