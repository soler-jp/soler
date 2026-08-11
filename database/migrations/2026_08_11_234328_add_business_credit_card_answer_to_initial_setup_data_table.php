<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('initial_setup_data', function (Blueprint $table) {
            $table->string('business_credit_card_answer')
                ->default('no')
                ->after('private_cash_answer');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('initial_setup_data', function (Blueprint $table) {
            $table->dropColumn('business_credit_card_answer');
        });
    }
};
