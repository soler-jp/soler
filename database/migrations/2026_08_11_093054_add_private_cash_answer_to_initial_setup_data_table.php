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
            $table->string('private_cash_answer')
                ->default('no')
                ->after('cash_on_hand_answer');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('initial_setup_data', function (Blueprint $table) {
            $table->dropColumn('private_cash_answer');
        });
    }
};
