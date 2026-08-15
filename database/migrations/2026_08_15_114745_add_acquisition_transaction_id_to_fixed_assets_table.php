<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->foreignId('acquisition_transaction_id')
                ->nullable()
                ->after('depreciation_method')
                ->constrained('transactions')
                ->nullOnDelete()
                ->comment('当年度取得時に作成した取得仕訳。過年度取得資産は null。');
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropForeign(['acquisition_transaction_id']);
            $table->dropColumn('acquisition_transaction_id');
        });
    }
};
