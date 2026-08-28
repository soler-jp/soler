<?php

namespace Database\Factories;

use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransactionProposal>
 */
class TransactionProposalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'proposal_batch_id' => ProposalBatch::factory(),
            'line_order' => 1,
            'date' => $this->faker->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'description' => $this->faker->optional()->sentence(3),
            'total_amount' => $this->faker->optional()->numberBetween(100, 50000),
            'counterparty_snapshot' => [
                'name' => $this->faker->company(),
                'formal_name' => $this->faker->optional()->company(),
                'invoice_number' => null,
                'invoice_status' => 'unknown',
            ],
            'tax_details' => [],
            'line_items' => [],
            'receipt_metadata' => ['source' => 'factory'],
            'memo' => $this->faker->optional()->sentence(),
            'status' => TransactionProposal::STATUS_UNREVIEWED,
        ];
    }
}
