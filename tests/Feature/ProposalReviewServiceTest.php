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
use Illuminate\Validation\ValidationException;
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
    public function transaction_proposalのoverrideを保存して解除できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review保存テスト']);
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => '手修正取引先',
            'formal_name' => '株式会社手修正取引先',
            'registration_number' => null,
        ]);
        $proposal = $this->createTransactionProposal($businessUnit, $user);
        $service = app(ProposalReviewService::class);

        $updated = $service->saveTransactionOverrides($proposal, [
            'date' => '2026-07-05',
            'description' => null,
            'counterparty_id' => $counterparty->id,
            'counterparty_name' => '手修正取引先',
            'counterparty_formal_name' => '株式会社手修正取引先',
            'counterparty_invoice_number' => null,
            'counterparty_invoice_status' => 'registered',
        ], $user);

        $this->assertTrue($updated->date_is_overridden);
        $this->assertSame('2026-07-05', $updated->overridden_date?->toDateString());
        $this->assertTrue($updated->description_is_overridden);
        $this->assertNull($updated->overridden_description);
        $this->assertTrue($updated->counterparty_id_is_overridden);
        $this->assertSame($counterparty->id, $updated->overridden_counterparty_id);
        $this->assertTrue($updated->counterparty_invoice_status_is_overridden);
        $this->assertSame('registered', $updated->overridden_counterparty_invoice_status);

        $review = $service->build($updated, $user);
        $this->assertSame('overridden', $review['date']['source']);
        $this->assertSame('2026-07-05', $review['date']['value']);
        $this->assertSame('overridden', $review['description']['source']);
        $this->assertNull($review['description']['value']);
        $this->assertSame($counterparty->id, $review['counterparty']['id']['value']);

        $cleared = $service->clearTransactionOverrides($updated, [
            'date',
            'description',
            'counterparty_id',
            'counterparty_name',
            'counterparty_formal_name',
            'counterparty_invoice_number',
            'counterparty_invoice_status',
        ], $user);

        $this->assertFalse($cleared->date_is_overridden);
        $this->assertNull($cleared->overridden_date);
        $this->assertFalse($cleared->description_is_overridden);
        $this->assertNull($cleared->overridden_description);
        $this->assertFalse($cleared->counterparty_id_is_overridden);
        $this->assertNull($cleared->overridden_counterparty_id);
    }

    #[Test]
    public function journal_proposalのoverrideを保存して解除できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review仕訳保存テスト']);
        $subAccount = $businessUnit->getSubAccountByName('通信費', '通信費');
        $proposal = $this->createTransactionProposal($businessUnit, $user);
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'sub_account_name' => '消耗品費',
            'amount' => 550,
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_sub_account_id' => $businessUnit->getSubAccountByName('消耗品費', '消耗品費')?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);
        $service = app(ProposalReviewService::class);

        $updated = $service->saveJournalOverrides($journalProposal, [
            'side' => JournalProposal::SIDE_CREDIT,
            'sub_account_id' => $subAccount?->id,
            'tax_type' => null,
            'amount' => 999,
        ], $user);

        $this->assertTrue($updated->side_is_overridden);
        $this->assertSame(JournalProposal::SIDE_CREDIT, $updated->overridden_side);
        $this->assertTrue($updated->sub_account_id_is_overridden);
        $this->assertSame($subAccount?->id, $updated->overridden_sub_account_id);
        $this->assertTrue($updated->tax_type_is_overridden);
        $this->assertNull($updated->overridden_tax_type);
        $this->assertTrue($updated->amount_is_overridden);
        $this->assertSame(999, $updated->overridden_amount);

        $review = $service->build($proposal->fresh(), $user);
        $reviewedJournal = $review['journal_proposals'][0];
        $this->assertSame('overridden', $reviewedJournal['side']['source']);
        $this->assertSame(JournalProposal::SIDE_CREDIT, $reviewedJournal['side']['value']);
        $this->assertSame('overridden', $reviewedJournal['tax_type']['source']);
        $this->assertNull($reviewedJournal['tax_type']['value']);

        $cleared = $service->clearJournalOverrides($updated, [
            'side',
            'sub_account_id',
            'tax_type',
            'amount',
        ], $user);

        $this->assertFalse($cleared->side_is_overridden);
        $this->assertNull($cleared->overridden_side);
        $this->assertFalse($cleared->sub_account_id_is_overridden);
        $this->assertNull($cleared->overridden_sub_account_id);
        $this->assertFalse($cleared->tax_type_is_overridden);
        $this->assertNull($cleared->overridden_tax_type);
        $this->assertFalse($cleared->amount_is_overridden);
        $this->assertNull($cleared->overridden_amount);
    }

    #[Test]
    public function 他事業体の参照先はoverrideに保存できない(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review境界テスト']);
        $otherBusinessUnit = $otherUser->createBusinessUnitWithDefaults(['name' => '提案review他事業体テスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $user);
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'sub_account_name' => '消耗品費',
            'amount' => 550,
            'tax_category' => TaxCategory::TAXABLE_10,
        ]);
        $foreignCounterparty = Counterparty::factory()->create([
            'business_unit_id' => $otherBusinessUnit->id,
            'name' => '他事業体取引先',
            'registration_number' => null,
        ]);
        $foreignSubAccount = $otherBusinessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $service = app(ProposalReviewService::class);

        try {
            $service->saveTransactionOverrides($proposal, [
                'counterparty_id' => $foreignCounterparty->id,
            ], $user);
            $this->fail('Expected ValidationException was not thrown for counterparty override.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('counterparty_id', $exception->errors());
        }

        try {
            $service->saveJournalOverrides($journalProposal, [
                'sub_account_id' => $foreignSubAccount?->id,
            ], $user);
            $this->fail('Expected ValidationException was not thrown for sub account override.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sub_account_id', $exception->errors());
        }
    }

    #[Test]
    public function 未知キーを含むoverrideは保存できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review未知キー保存テスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $user);

        try {
            app(ProposalReviewService::class)->saveTransactionOverrides($proposal, [
                'unknown_field' => 'unexpected',
            ], $user);
            $this->fail('Expected ValidationException was not thrown for unknown override field.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('overrides', $exception->errors());
        }
    }

    #[Test]
    public function 不正なenum値のoverrideは保存できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review不正enumテスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $user);
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'sub_account_name' => '消耗品費',
            'amount' => 550,
            'tax_category' => TaxCategory::TAXABLE_10,
        ]);

        try {
            app(ProposalReviewService::class)->saveTransactionOverrides($proposal, [
                'counterparty_invoice_status' => 'bogus',
            ], $user);
            $this->fail('Expected ValidationException was not thrown for invalid invoice status.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('counterparty_invoice_status', $exception->errors());
        }

        try {
            app(ProposalReviewService::class)->saveJournalOverrides($journalProposal, [
                'side' => 'invalid',
                'tax_type' => 'not_a_type',
            ], $user);
            $this->fail('Expected ValidationException was not thrown for invalid journal enums.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('side', $exception->errors());
            $this->assertArrayHasKey('tax_type', $exception->errors());
        }
    }

    #[Test]
    public function 存在しないidや上限超過金額のoverrideは保存できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review存在しないidテスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $user);
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'sub_account_name' => '消耗品費',
            'amount' => 550,
            'tax_category' => TaxCategory::TAXABLE_10,
        ]);

        try {
            app(ProposalReviewService::class)->saveTransactionOverrides($proposal, [
                'counterparty_id' => 999999,
            ], $user);
            $this->fail('Expected ValidationException was not thrown for missing counterparty id.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('counterparty_id', $exception->errors());
        }

        try {
            app(ProposalReviewService::class)->saveJournalOverrides($journalProposal, [
                'sub_account_id' => 999999,
                'amount' => 1000000000000,
            ], $user);
            $this->fail('Expected ValidationException was not thrown for invalid journal override input.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sub_account_id', $exception->errors());
            $this->assertArrayHasKey('amount', $exception->errors());
        }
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

    #[Test]
    public function actorがnullだとoverrideを保存できない(): void
    {
        $owner = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '提案review保存null actorテスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $owner);

        $this->expectException(AuthorizationException::class);

        app(ProposalReviewService::class)->saveTransactionOverrides($proposal, [
            'description' => '手修正摘要',
        ], null);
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
