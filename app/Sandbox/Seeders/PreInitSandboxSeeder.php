<?php

namespace App\Sandbox\Seeders;

use App\Models\User;

class PreInitSandboxSeeder
{
    public function run(User $user): void
    {
        $user->createBusinessUnitWithDefaults([
            'name' => __('sandbox.seeds.pre_init.business_unit_name'),
        ]);
    }
}
