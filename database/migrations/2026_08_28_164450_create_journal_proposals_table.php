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
        Schema::create('journal_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_proposal_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_order');
            $table->string('side');
            $table->string('account_name', 100)->nullable();
            $table->string('sub_account_name', 100)->nullable();
            $table->integer('amount');
            $table->string('tax_category', 20)->nullable();
            $table->foreignId('resolved_sub_account_id')->nullable()->constrained('sub_accounts')->restrictOnDelete();
            $table->string('resolved_tax_type', 50)->nullable();
            $table->string('overridden_side')->nullable();
            $table->boolean('side_is_overridden')->default(false);
            $table->foreignId('overridden_sub_account_id')->nullable()->constrained('sub_accounts')->restrictOnDelete();
            $table->boolean('sub_account_id_is_overridden')->default(false);
            $table->string('overridden_tax_type', 50)->nullable();
            $table->boolean('tax_type_is_overridden')->default(false);
            $table->integer('overridden_amount')->nullable();
            $table->boolean('amount_is_overridden')->default(false);
            $table->timestamps();

            $table->unique(['transaction_proposal_id', 'line_order']);
            $table->index('transaction_proposal_id');
            $table->index('resolved_sub_account_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('journal_proposals');
    }
};
