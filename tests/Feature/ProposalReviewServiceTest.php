<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Services\ProposalReviewService;
use App\Support\TaxCategory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProposalReviewServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function resolverの解決値をレビュー表示に使える(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review解決値テスト']);
        $resolvedCounterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => '既存取引先',
            'formal_name' => '株式会社既存取引先',
            'registration_number' => null,
        ]);
        $resolvedSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $proposal = $this->createTransactionProposal($businessUnit, $user, [
            'resolved_counterparty_id' => $resolvedCounterparty->id,
        ]);
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'sub_account_name' => '消耗品費',
            'amount' => 550,
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_sub_account_id' => $resolvedSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);

        $review = app(ProposalReviewService::class)->build($proposal, $user);
        $reviewedJournal = $review['journal_proposals'][0];

        $this->assertSame('resolved', $review['counterparty']['id']['source']);
        $this->assertSame($resolvedCounterparty->id, $review['counterparty']['id']['value']);
        $this->assertSame('既存取引先', $review['counterparty']['id']['display_value']);
        $this->assertFalse($review['counterparty']['id']['is_unresolved']);
        $this->assertSame('raw', $review['counterparty']['name']['source']);
        $this->assertSame('サンプル百貨店', $review['counterparty']['name']['value']);
        $this->assertSame('resolved', $reviewedJournal['sub_account']['source']);
        $this->assertSame($resolvedSubAccount?->id, $reviewedJournal['sub_account']['value']);
        $this->assertSame('消耗品費', $reviewedJournal['sub_account']['display_value']);
        $this->assertSame('resolved', $reviewedJournal['tax_type']['source']);
        $this->assertSame(JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10, $reviewedJournal['tax_type']['value']);
        $this->assertSame(
            __('transactions.journal_form.tax_type_labels.'.JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10),
            $reviewedJournal['tax_type']['display_value'],
        );
        $this->assertSame($journalProposal->id, $reviewedJournal['id']);
    }

    #[Test]
    public function overrideはnullを含めて最優先される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案reviewoverrideテスト']);
        $resolvedCounterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => '既存取引先',
            'registration_number' => null,
        ]);
        $overriddenCounterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => '手修正取引先',
            'registration_number' => null,
        ]);
        $resolvedSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $overriddenSubAccount = $businessUnit->getSubAccountByName('通信費', '通信費');
        $proposal = $this->createTransactionProposal($businessUnit, $user, [
            'resolved_counterparty_id' => $resolvedCounterparty->id,
            'overridden_date' => '2026-07-03',
            'date_is_overridden' => true,
            'overridden_description' => null,
            'description_is_overridden' => true,
            'overridden_counterparty_id' => $overriddenCounterparty->id,
            'counterparty_id_is_overridden' => true,
            'overridden_counterparty_name' => '手修正取引先',
            'counterparty_name_is_overridden' => true,
            'overridden_counterparty_invoice_number' => null,
            'counterparty_invoice_number_is_overridden' => true,
        ]);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'sub_account_name' => '消耗品費',
            'amount' => 550,
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_sub_account_id' => $resolvedSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            'overridden_side' => JournalProposal::SIDE_CREDIT,
            'side_is_overridden' => true,
            'overridden_sub_account_id' => $overriddenSubAccount?->id,
            'sub_account_id_is_overridden' => true,
            'overridden_tax_type' => null,
            'tax_type_is_overridden' => true,
            'overridden_amount' => 999,
            'amount_is_overridden' => true,
        ]);

        $review = app(ProposalReviewService::class)->build($proposal, $user);
        $reviewedJournal = $review['journal_proposals'][0];

        $this->assertSame('overridden', $review['date']['source']);
        $this->assertSame('2026-07-03', $review['date']['value']);
        $this->assertSame('overridden', $review['description']['source']);
        $this->assertNull($review['description']['value']);
        $this->assertSame('overridden', $review['counterparty']['id']['source']);
        $this->assertSame($overriddenCounterparty->id, $review['counterparty']['id']['value']);
        $this->assertSame('手修正取引先', $review['counterparty']['id']['display_value']);
        $this->assertSame('overridden', $review['counterparty']['invoice_number']['source']);
        $this->assertNull($review['counterparty']['invoice_number']['value']);
        $this->assertFalse($review['counterparty']['invoice_number']['is_unresolved']);
        $this->assertSame('overridden', $reviewedJournal['side']['source']);
        $this->assertSame(JournalProposal::SIDE_CREDIT, $reviewedJournal['side']['value']);
        $this->assertSame('overridden', $reviewedJournal['sub_account']['source']);
        $this->assertSame($overriddenSubAccount?->id, $reviewedJournal['sub_account']['value']);
        $this->assertSame('通信費', $reviewedJournal['sub_account']['display_value']);
        $this->assertSame('overridden', $reviewedJournal['tax_type']['source']);
        $this->assertNull($reviewedJournal['tax_type']['value']);
        $this->assertNull($reviewedJournal['tax_type']['display_value']);
        $this->assertSame('overridden', $reviewedJournal['amount']['source']);
        $this->assertSame(999, $reviewedJournal['amount']['value']);
    }

    #[Test]
    public function 未解決項目はraw値と未解決フラグで返す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review未解決テスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $user);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'sub_account_name' => '未解決補助',
            'amount' => 550,
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_sub_account_id' => null,
            'resolved_tax_type' => null,
        ]);

        $review = app(ProposalReviewService::class)->build($proposal, $user);
        $reviewedJournal = $review['journal_proposals'][0];

        $this->assertSame('raw', $review['counterparty']['id']['source']);
        $this->assertNull($review['counterparty']['id']['value']);
        $this->assertSame('サンプル百貨店', $review['counterparty']['id']['display_value']);
        $this->assertTrue($review['counterparty']['id']['is_unresolved']);
        $this->assertSame('raw', $reviewedJournal['sub_account']['source']);
        $this->assertNull($reviewedJournal['sub_account']['value']);
        $this->assertSame('未解決補助', $reviewedJournal['sub_account']['display_value']);
        $this->assertTrue($reviewedJournal['sub_account']['is_unresolved']);
        $this->assertSame('raw', $reviewedJournal['tax_type']['source']);
        $this->assertNull($reviewedJournal['tax_type']['value']);
        $this->assertSame(TaxCategory::TAXABLE_10, $reviewedJournal['tax_type']['display_value']);
        $this->assertTrue($reviewedJournal['tax_type']['is_unresolved']);
    }

    #[Test]
    public function 他ユーザーはレビュー表示値を解決できない(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '提案review認可テスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $owner);

        $this->expectException(AuthorizationException::class);

        app(ProposalReviewService::class)->build($proposal, $otherUser);
    }

    #[Test]
    public function actorがnullだとレビュー表示値を解決できない(): void
    {
        $owner = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '提案reviewnull actorテスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $owner);

        $this->expectException(AuthorizationException::class);

        app(ProposalReviewService::class)->build($proposal, null);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createTransactionProposal(BusinessUnit $businessUnit, User $user, array $overrides = []): TransactionProposal
    {
        $batch = ProposalBatch::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'created_by' => $user->id,
        ]);

        return TransactionProposal::factory()->create(array_merge([
            'proposal_batch_id' => $batch->id,
            'date' => '2026-07-02',
            'description' => 'ノートとペンの購入',
            'counterparty_snapshot' => [
                'name' => 'サンプル百貨店',
                'formal_name' => '株式会社サンプルストア',
                'invoice_number' => null,
                'invoice_status' => 'unknown',
            ],
            'receipt_metadata' => ['time' => '20:58'],
            'tax_details' => [],
            'line_items' => [],
            'fiscal_year_id' => null,
        ], $overrides));
    }
}
