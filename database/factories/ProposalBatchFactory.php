<?php

namespace Database\Factories;

use App\Models\BusinessUnit;
use App\Models\ProposalBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProposalBatch>
 */
class ProposalBatchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_unit_id' => BusinessUnit::factory(),
            'source_type' => ProposalBatch::SOURCE_TYPE_RECEIPT_LLM,
            'source_metadata' => ['provider' => 'factory'],
            'raw_payload' => [
                'format' => 'soler-journal-proposal',
                'version' => 2,
                'transactions' => [],
            ],
            'status' => ProposalBatch::STATUS_PROCESSING,
            'created_by' => User::factory(),
        ];
    }
}
