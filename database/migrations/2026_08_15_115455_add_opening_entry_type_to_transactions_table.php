<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('opening_entry_type', 32)
                ->nullable()
                ->after('is_opening_entry')
                ->comment("期首仕訳の種別。'general' = 一般 (現金・銀行・棚卸など), 'fixed_asset' = 固定資産専用");
        });

        // 既存の is_opening_entry=true 行は全て一般扱い。
        DB::table('transactions')
            ->where('is_opening_entry', true)
            ->update(['opening_entry_type' => 'general']);
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn('opening_entry_type');
        });
    }
};
