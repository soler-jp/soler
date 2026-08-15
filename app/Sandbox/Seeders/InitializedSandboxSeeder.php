<?php

namespace App\Sandbox\Seeders;

use App\Models\BusinessUnit;
use App\Models\InitialSetupData;
use App\Models\User;
use App\Setup\Initializers\GeneralBusinessInitializer;

class InitializedSandboxSeeder
{
    public function __construct(
        private GeneralBusinessInitializer $initializer,
    ) {}

    public function run(User $user): void
    {
        $this->initializer->initialize($user, [
            'name' => __('sandbox.seeds.initialized.business_unit_name'),
            'type' => BusinessUnit::TYPE_GENERAL,
            'year' => now()->year,
            'is_taxable' => false,
            'is_tax_exclusive' => false,
            'opening_context' => InitialSetupData::OPENING_CONTEXT_FIRST_YEAR,
            'opening_entries' => [],
            'revenue_sub_accounts' => [],
        ]);
    }
}
