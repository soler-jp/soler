<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_units', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('business_units', function (Blueprint $table) {
            $table->renameColumn('user_id', 'responsible_user_id');
        });

        Schema::table('business_units', function (Blueprint $table) {
            $table->foreign('responsible_user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('business_units', function (Blueprint $table) {
            $table->dropForeign(['responsible_user_id']);
        });

        Schema::table('business_units', function (Blueprint $table) {
            $table->renameColumn('responsible_user_id', 'user_id');
        });

        Schema::table('business_units', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }
};
