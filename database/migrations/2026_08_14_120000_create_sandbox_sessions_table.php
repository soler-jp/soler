<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sandbox_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->string('seed_type');
            $table->string('issued_ip', 45);
            $table->dateTime('expires_at');
            $table->timestamps();

            $table->index('expires_at');
            $table->index('created_at');
            $table->index(['issued_ip', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sandbox_sessions');
    }
};
