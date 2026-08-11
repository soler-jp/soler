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
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sub_account_id')->constrained()->cascadeOnDelete()->unique();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->integer('sort_order')->default(1000);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_unit_id', 'name']);
            $table->index(['business_unit_id', 'is_active', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
    }
};
