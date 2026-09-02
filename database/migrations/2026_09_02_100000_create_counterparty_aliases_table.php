<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counterparty_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('counterparty_id')->constrained()->cascadeOnDelete();
            $table->string('source', 32);
            $table->string('normalized_key', 255);
            $table->string('raw_pattern', 512)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_unit_id', 'source', 'normalized_key'], 'counterparty_aliases_unique');
            $table->index(['business_unit_id', 'normalized_key'], 'counterparty_aliases_bu_key_index');
            $table->index('counterparty_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counterparty_aliases');
    }
};
