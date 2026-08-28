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
        Schema::create('transaction_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_order');
            $table->foreignId('fiscal_year_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('description', 500)->nullable();
            $table->integer('total_amount')->nullable();
            $table->json('counterparty_snapshot')->nullable();
            $table->json('tax_details')->nullable();
            $table->json('line_items')->nullable();
            $table->json('receipt_metadata')->nullable();
            $table->text('memo')->nullable();
            $table->foreignId('resolved_counterparty_id')->nullable()->constrained('counterparties')->restrictOnDelete();
            $table->date('overridden_date')->nullable();
            $table->boolean('date_is_overridden')->default(false);
            $table->string('overridden_description', 500)->nullable();
            $table->boolean('description_is_overridden')->default(false);
            $table->foreignId('overridden_counterparty_id')->nullable()->constrained('counterparties')->restrictOnDelete();
            $table->boolean('counterparty_id_is_overridden')->default(false);
            $table->string('overridden_counterparty_name', 200)->nullable();
            $table->boolean('counterparty_name_is_overridden')->default(false);
            $table->string('overridden_counterparty_formal_name', 200)->nullable();
            $table->boolean('counterparty_formal_name_is_overridden')->default(false);
            $table->string('overridden_counterparty_invoice_number', 20)->nullable();
            $table->boolean('counterparty_invoice_number_is_overridden')->default(false);
            $table->string('overridden_counterparty_invoice_status', 20)->nullable();
            $table->boolean('counterparty_invoice_status_is_overridden')->default(false);
            $table->string('status')->default('unreviewed');
            $table->foreignId('transaction_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['proposal_batch_id', 'line_order']);
            $table->index(['proposal_batch_id', 'status']);
            $table->index('resolved_counterparty_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_proposals');
    }
};
