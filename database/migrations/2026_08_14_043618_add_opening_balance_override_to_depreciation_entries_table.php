<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('depreciation_entries', function (Blueprint $table) {
            $table->unsignedInteger('opening_balance_override')
                ->nullable()
                ->after('is_manually_adjusted')
                ->comment('その年度の期首簿価を手動で上書きした値。null なら前年度末残高から継承。');
        });
    }

    public function down(): void
    {
        Schema::table('depreciation_entries', function (Blueprint $table) {
            $table->dropColumn('opening_balance_override');
        });
    }
};
