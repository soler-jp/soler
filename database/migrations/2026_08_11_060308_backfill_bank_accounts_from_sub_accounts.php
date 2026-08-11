<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('bank_accounts')) {
            return;
        }

        $timestamp = now();

        $rows = DB::table('sub_accounts')
            ->join('accounts', 'accounts.id', '=', 'sub_accounts.account_id')
            ->leftJoin('bank_accounts', 'bank_accounts.sub_account_id', '=', 'sub_accounts.id')
            ->where('accounts.name', 'その他の預金')
            ->whereColumn('sub_accounts.name', '!=', 'accounts.name')
            ->whereNull('bank_accounts.id')
            ->orderBy('sub_accounts.id')
            ->get([
                'accounts.business_unit_id',
                'sub_accounts.id as sub_account_id',
                'sub_accounts.name',
            ])
            ->map(fn (object $row): array => [
                'business_unit_id' => $row->business_unit_id,
                'sub_account_id' => $row->sub_account_id,
                'name' => $row->name,
                'display_name' => null,
                'sort_order' => 1000,
                'is_active' => true,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])
            ->all();

        if ($rows !== []) {
            DB::table('bank_accounts')->insert($rows);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $ids = DB::table('bank_accounts')
            ->join('sub_accounts', 'sub_accounts.id', '=', 'bank_accounts.sub_account_id')
            ->join('accounts', 'accounts.id', '=', 'sub_accounts.account_id')
            ->where('accounts.name', 'その他の預金')
            ->whereColumn('bank_accounts.name', '=', 'sub_accounts.name')
            ->pluck('bank_accounts.id');

        if ($ids->isNotEmpty()) {
            DB::table('bank_accounts')->whereIn('id', $ids->all())->delete();
        }
    }
};
