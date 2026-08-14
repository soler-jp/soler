<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('depreciation_entries', function (Blueprint $table) {
            $table->boolean('is_manually_adjusted')
                ->default(false)
                ->after('deductible_amount')
                ->comment('手動で金額調整済みかどうか');
        });
    }

    public function down(): void
    {
        Schema::table('depreciation_entries', function (Blueprint $table) {
            $table->dropColumn('is_manually_adjusted');
        });
    }
};
