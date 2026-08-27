<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_access_tokens', function (Blueprint $table) {
            $table->foreignId('business_unit_id')
                ->nullable()
                ->after('user_id')
                ->constrained()
                ->cascadeOnDelete();
        });

        DB::table('mcp_access_tokens')
            ->select(['id', 'user_id'])
            ->orderBy('id')
            ->chunkById(100, function ($tokens): void {
                foreach ($tokens as $token) {
                    $businessUnitIds = DB::table('business_unit_memberships')
                        ->where('user_id', $token->user_id)
                        ->pluck('business_unit_id')
                        ->unique()
                        ->values();

                    if ($businessUnitIds->count() !== 1) {
                        throw new RuntimeException(
                            "user_id={$token->user_id} のトークン(id={$token->id})に対応する事業体を一意に特定できません。"
                        );
                    }

                    DB::table('mcp_access_tokens')
                        ->where('id', $token->id)
                        ->update(['business_unit_id' => $businessUnitIds->first()]);
                }
            });

        if (DB::table('mcp_access_tokens')->whereNull('business_unit_id')->exists()) {
            throw new RuntimeException('business_unit_id をバックフィルできないトークンが残っています。');
        }

        Schema::table('mcp_access_tokens', function (Blueprint $table) {
            $table->foreignId('business_unit_id')
                ->nullable(false)
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('mcp_access_tokens', function (Blueprint $table) {
            $table->dropForeign(['business_unit_id']);
            $table->dropColumn('business_unit_id');
        });
    }
};
