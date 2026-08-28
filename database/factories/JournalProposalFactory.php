<?php

namespace Database\Factories;

use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\TransactionProposal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JournalProposal>
 */
class JournalProposalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transaction_proposal_id' => TransactionProposal::factory(),
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'sub_account_name' => null,
            'amount' => $this->faker->numberBetween(100, 50000),
            'tax_category' => '課税10%',
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ];
    }
}
