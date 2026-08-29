<?php

namespace Tests\Feature;

use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\ProposalBatch;
use App\Models\Transaction;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Support\TaxCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProposalModelsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function proposal系モデルのrelationとbusiness_unit解決ができる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案モデルテスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => '提案先',
        ]);
        $subAccount = $businessUnit->getAccountByName('消耗品費')
            ?->subAccounts()
            ->firstOrFail();
        $transaction = Transaction::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_id' => $counterparty->id,
        ]);

        $batch = ProposalBatch::query()->create([
            'business_unit_id' => $businessUnit->id,
            'source_type' => ProposalBatch::SOURCE_TYPE_RECEIPT_LLM,
            'source_metadata' => ['provider' => 'test'],
            'raw_payload' => ['format' => 'soler-journal-proposal', 'version' => 1],
            'status' => ProposalBatch::STATUS_REVIEWING,
            'created_by' => $user->id,
        ]);

        $proposal = TransactionProposal::query()->create([
            'proposal_batch_id' => $batch->id,
            'line_order' => 1,
            'fiscal_year_id' => $fiscalYear->id,
            'date' => '2026-07-02',
            'description' => 'ノートとペンの購入',
            'total_amount' => 550,
            'counterparty_snapshot' => [
                'name' => 'サンプル百貨店',
                'formal_name' => '株式会社サンプルストア',
                'invoice_number' => null,
                'invoice_status' => 'unknown',
            ],
            'tax_details' => [
                ['tax_category' => TaxCategory::TAXABLE_10, 'taxable_amount' => 500, 'tax_amount' => 50],
            ],
            'line_items' => [
                ['description' => 'ノートとペン', 'amount' => 550, 'tax_category' => TaxCategory::TAXABLE_10],
            ],
            'receipt_metadata' => ['time' => '20:58'],
            'memo' => 'レビュー待ち',
            'resolved_counterparty_id' => $counterparty->id,
            'status' => TransactionProposal::STATUS_APPROVED,
            'transaction_id' => $transaction->id,
            'reviewed_by' => $user->id,
            'reviewed_at' => '2026-07-03 09:00:00',
        ]);

        $journalProposal = JournalProposal::query()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'sub_account_name' => null,
            'amount' => 550,
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_sub_account_id' => $subAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);

        $this->assertTrue($batch->transactionProposals->contains($proposal));
        $this->assertTrue($proposal->proposalBatch->is($batch));
        $this->assertTrue($proposal->journalProposals->contains($journalProposal));
        $this->assertTrue($journalProposal->transactionProposal->is($proposal));
        $this->assertTrue($proposal->fiscalYear->is($fiscalYear));
        $this->assertTrue($proposal->resolvedCounterparty->is($counterparty));
        $this->assertTrue($proposal->transaction->is($transaction));
        $this->assertTrue($proposal->reviewer->is($user));
        $this->assertTrue($journalProposal->resolvedSubAccount?->is($subAccount));
        $this->assertTrue($batch->resolveBusinessUnit()->is($businessUnit));
        $this->assertTrue($proposal->resolveBusinessUnit()->is($businessUnit));
        $this->assertTrue($journalProposal->resolveBusinessUnit()->is($businessUnit));
    }

    #[Test]
    public function proposal系モデルのcastsが期待どおりに効く(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案castテスト']);
        $batch = ProposalBatch::query()->create([
            'business_unit_id' => $businessUnit->id,
            'source_type' => ProposalBatch::SOURCE_TYPE_RECEIPT_LLM,
            'source_metadata' => ['provider' => 'test'],
            'raw_payload' => ['format' => 'soler-journal-proposal', 'version' => 1],
            'status' => ProposalBatch::STATUS_PROCESSING,
            'created_by' => $user->id,
        ]);

        $proposal = TransactionProposal::query()->create([
            'proposal_batch_id' => $batch->id,
            'line_order' => 1,
            'date' => '2026-07-02',
            'counterparty_snapshot' => ['name' => 'A社'],
            'tax_details' => [],
            'line_items' => [],
            'receipt_metadata' => ['time' => '20:58'],
            'date_is_overridden' => true,
            'description_is_overridden' => false,
            'counterparty_id_is_overridden' => true,
            'counterparty_name_is_overridden' => false,
            'counterparty_formal_name_is_overridden' => true,
            'counterparty_invoice_number_is_overridden' => false,
            'counterparty_invoice_status_is_overridden' => true,
            'reviewed_at' => '2026-07-03 09:00:00',
        ]);

        $journalProposal = JournalProposal::query()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_CREDIT,
            'amount' => 299,
            'side_is_overridden' => true,
            'sub_account_id_is_overridden' => false,
            'tax_type_is_overridden' => true,
            'overridden_amount' => 199,
            'amount_is_overridden' => true,
        ]);

        $this->assertSame([JournalProposal::SIDE_DEBIT, JournalProposal::SIDE_CREDIT], JournalProposal::SIDES);

        $this->assertIsArray($batch->source_metadata);
        $this->assertIsArray($batch->raw_payload);
        $this->assertSame('2026-07-02', $proposal->date?->toDateString());
        $this->assertIsArray($proposal->counterparty_snapshot);
        $this->assertIsArray($proposal->tax_details);
        $this->assertIsArray($proposal->line_items);
        $this->assertIsArray($proposal->receipt_metadata);
        $this->assertTrue($proposal->date_is_overridden);
        $this->assertTrue($proposal->counterparty_id_is_overridden);
        $this->assertTrue($proposal->counterparty_formal_name_is_overridden);
        $this->assertTrue($proposal->counterparty_invoice_status_is_overridden);
        $this->assertSame('2026-07-03 09:00:00', $proposal->reviewed_at?->format('Y-m-d H:i:s'));
        $this->assertSame(299, $journalProposal->amount);
        $this->assertTrue($journalProposal->side_is_overridden);
        $this->assertTrue($journalProposal->tax_type_is_overridden);
        $this->assertSame(199, $journalProposal->overridden_amount);
        $this->assertTrue($journalProposal->amount_is_overridden);
    }
}
