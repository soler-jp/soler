<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Services\ProposalResolver;
use App\Support\TaxCategory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProposalResolverTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    #[Group('mysql')]
    public function 課税事業者のproposalに年度と税区分の解決値を保存できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolverテスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();

        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $expenseEntry = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_tax_type' => null,
        ]);
        $salesEntry = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '売上高',
            'tax_category' => TaxCategory::REDUCED_8,
            'resolved_tax_type' => null,
        ]);
        $exemptEntry = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 3,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '売上高',
            'tax_category' => TaxCategory::EXEMPT,
            'resolved_tax_type' => null,
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame(2026, $resolved->fiscalYear?->year);
        $this->assertSame(
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            $expenseEntry->fresh()->resolved_tax_type,
        );
        $this->assertSame(
            JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
            $salesEntry->fresh()->resolved_tax_type,
        );
        $this->assertSame(
            JournalEntry::TAX_TYPE_EXEMPT,
            $exemptEntry->fresh()->resolved_tax_type,
        );
    }

    #[Test]
    #[Group('mysql')]
    public function 解決に必要な情報が不足しているtaxable区分はnullのままにする(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver不足テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();

        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $missingAccountEntry = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '存在しない科目',
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_tax_type' => null,
        ]);
        $unsupportedEntry = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '売上高',
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_tax_type' => null,
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame(2026, $resolved->fiscalYear?->year);
        $this->assertNull($missingAccountEntry->fresh()->resolved_tax_type);
        $this->assertNull($unsupportedEntry->fresh()->resolved_tax_type);
    }

    #[Test]
    #[Group('mysql')]
    public function 免税事業者ではtaxable区分をdeemed_taxable区分に変換する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver免税テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => false])->save();

        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $expenseEntry = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_tax_type' => null,
        ]);
        $salesEntry = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '売上高',
            'tax_category' => TaxCategory::REDUCED_8,
            'resolved_tax_type' => null,
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame($fiscalYear->id, $resolved->fiscal_year_id);
        $this->assertSame(
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
            $expenseEntry->fresh()->resolved_tax_type,
        );
        $this->assertSame(
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10,
            $salesEntry->fresh()->resolved_tax_type,
        );
    }

    #[Test]
    public function 他ユーザーはproposalを解決できない(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '提案resolver認可テスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $owner, '2026-07-02');

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage(__('proposals.validation.business_unit_forbidden'));

        app(ProposalResolver::class)->resolve($proposal, $otherUser);
    }

    #[Test]
    #[Group('mysql')]
    public function 会計年度を解決できないproposalはfiscal_year_idとtax_typeを未解決のままにする(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver年度未解決テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();

        $proposal = $this->createTransactionProposal($businessUnit, $user, '2025-12-31');
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_tax_type' => null,
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertNull($resolved->fiscal_year_id);
        $this->assertNull($journalProposal->fresh()->resolved_tax_type);
    }

    #[Test]
    #[Group('mysql')]
    public function resolve_fiscal_year_onlyは日付変更に応じて年度を更新する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver年度再解決テスト']);
        $firstFiscalYear = $businessUnit->createFiscalYear(2025, $user);
        $secondFiscalYear = $businessUnit->createFiscalYear(2026, $user);

        $proposal = $this->createTransactionProposal($businessUnit, $user, '2025-12-31');
        $proposal->forceFill(['fiscal_year_id' => $firstFiscalYear->id])->save();
        $proposal->forceFill(['date' => '2026-01-01'])->save();

        $resolved = app(ProposalResolver::class)->resolveFiscalYearOnly($proposal, $user);

        $this->assertSame($secondFiscalYear->id, $resolved->fiscal_year_id);
    }

    #[Test]
    #[Group('mysql')]
    public function resolve_fiscal_year_onlyは既存のresolved_tax_typeを保持する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver税区分保持テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true]);
        $fiscalYear->save();

        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $proposal->forceFill(['fiscal_year_id' => $fiscalYear->id])->save();
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'tax_category' => TaxCategory::TAXABLE_10,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);

        $proposal->forceFill(['date' => '2026-08-01'])->save();

        $resolved = app(ProposalResolver::class)->resolveFiscalYearOnly($proposal, $user);

        $this->assertSame($fiscalYear->id, $resolved->fiscal_year_id);
        $this->assertSame(
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            $journalProposal->fresh()->resolved_tax_type,
        );
    }

    private function createTransactionProposal(
        BusinessUnit $businessUnit,
        User $user,
        string $date,
    ): TransactionProposal {
        $batch = ProposalBatch::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'created_by' => $user->id,
        ]);

        return TransactionProposal::factory()->create([
            'proposal_batch_id' => $batch->id,
            'date' => $date,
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
        ]);
    }
}
