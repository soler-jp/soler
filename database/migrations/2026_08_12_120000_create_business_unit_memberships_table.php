<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_unit_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->comment('この事業所での役割');
            $table->timestamps();

            $table->unique(['business_unit_id', 'user_id']);
        });

        // 既存 business_units.user_id を ROLE_MANAGER の membership としてバックフィルする。
        // この時点ではまだカラム名は user_id。次の migration で responsible_user_id へ rename する。
        $now = now();

        DB::table('business_units')
            ->select('id', 'user_id')
            ->orderBy('id')
            ->get()
            ->each(function ($row) use ($now): void {
                DB::table('business_unit_memberships')->insertOrIgnore([
                    'business_unit_id' => $row->id,
                    'user_id' => $row->user_id,
                    'role' => 'manager',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_unit_memberships');
    }
};
