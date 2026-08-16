<?php

namespace Database\Factories;

use App\Models\DepreciationEntry;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DepreciationEntry>
 */
class DepreciationEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fiscal_year_id' => FiscalYear::factory(),
            'fixed_asset_id' => FixedAsset::factory(),
            'months' => 12,
            'ordinary_amount' => 0,
            'special_amount' => 0,
            'total_amount' => 0,
            'business_usage_ratio' => 1.00,
            'deductible_amount' => 0,
            'is_manually_adjusted' => false,
        ];
    }
}
