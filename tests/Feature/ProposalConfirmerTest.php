<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Services\ProposalConfirmer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProposalConfirmerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function proposalを承認するとtransactionを登録してbatchも完了できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案承認テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();
        $debitSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $creditSubAccount = $businessUnit->getSubAccountByName('事業主借', '事業主借');
        $proposal = $this->createTransactionProposal($businessUnit, $user, [
            'fiscal_year_id' => $fiscalYear->id,
            'status' => TransactionProposal::STATUS_UNREVIEWED,
        ]);

        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'amount' => 550,
            'resolved_sub_account_id' => $debitSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '事業主借',
            'amount' => 550,
            'tax_category' => null,
            'resolved_sub_account_id' => $creditSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);

        $confirmed = app(ProposalConfirmer::class)->confirm($proposal, $user);

        $this->assertSame(TransactionProposal::STATUS_APPROVED, $confirmed->status);
        $this->assertSame($user->id, $confirmed->reviewed_by);
        $this->assertNotNull($confirmed->reviewed_at);
        $this->assertNotNull($confirmed->transaction_id);
        $this->assertSame(ProposalBatch::STATUS_COMPLETED, $confirmed->proposalBatch->fresh()->status);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('journal_entries', 2);

        $transaction = $confirmed->transaction;

        $this->assertNotNull($transaction);
        $this->assertSame($fiscalYear->id, $transaction->fiscal_year_id);
        $this->assertSame('2026-07-02', $transaction->date?->toDateString());
        $this->assertSame('ノートとペンの購入', $transaction->description);
        $this->assertSame($user->id, $transaction->created_by);
    }

    #[Test]
    public function counterparty項目をoverrideしたproposalは新規取引先を作成して承認できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案承認取引先作成テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();
        $proposal = $this->createTransactionProposal($businessUnit, $user, [
            'fiscal_year_id' => $fiscalYear->id,
            'resolved_counterparty_id' => null,
            'counterparty_name_is_overridden' => true,
            'overridden_counterparty_name' => '  提案先ストア  ',
            'counterparty_formal_name_is_overridden' => true,
            'overridden_counterparty_formal_name' => ' 株式会社提案先ストア ',
            'counterparty_invoice_number_is_overridden' => true,
            'overridden_counterparty_invoice_number' => ' 1234567890123 ',
            'counterparty_invoice_status_is_overridden' => true,
            'overridden_counterparty_invoice_status' => 'registered',
            'date_is_overridden' => true,
            'overridden_date' => '2026-08-10',
        ]);
        $debitSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $creditSubAccount = $businessUnit->getSubAccountByName('事業主借', '事業主借');

        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'amount' => 1100,
            'resolved_sub_account_id' => $debitSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '事業主借',
            'amount' => 1100,
            'tax_category' => null,
            'resolved_sub_account_id' => $creditSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);

        $confirmed = app(ProposalConfirmer::class)->confirm($proposal, $user);
        $counterparty = Counterparty::query()->where('name', '提案先ストア')->sole();

        $this->assertSame($counterparty->id, $confirmed->transaction?->counterparty_id);
        $this->assertSame('株式会社提案先ストア', $counterparty->formal_name);
        $this->assertSame('T1234567890123', $counterparty->registration_number);
        $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $counterparty->qualification_status);
        $this->assertCount(2, $counterparty->qualificationEvents);
        $this->assertSame('2026-08-10', $confirmed->transaction?->date?->toDateString());
    }

    #[Test]
    public function 未解決の補助科目が残っているproposalは承認できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案承認未解決テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $proposal = $this->createTransactionProposal($businessUnit, $user);
        $creditSubAccount = $businessUnit->getSubAccountByName('事業主借', '事業主借');

        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'resolved_sub_account_id' => null,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '事業主借',
            'tax_category' => null,
            'resolved_sub_account_id' => $creditSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('proposals.validation.unresolved_sub_account'));

        app(ProposalConfirmer::class)->confirm($proposal, $user);
    }

    #[Test]
    public function 片側仕訳だけのproposalは承認できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案承認片側テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $proposal = $this->createTransactionProposal($businessUnit, $user);
        $debitSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');

        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'resolved_sub_account_id' => $debitSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('proposals.validation.incomplete_journal_sides'));

        app(ProposalConfirmer::class)->confirm($proposal, $user);
    }

    #[Test]
    public function 承認済みproposalのconfirmはtransactionを重複作成しない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案承認冪等テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();
        $debitSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $creditSubAccount = $businessUnit->getSubAccountByName('事業主借', '事業主借');
        $proposal = $this->createTransactionProposal($businessUnit, $user, [
            'fiscal_year_id' => $fiscalYear->id,
        ]);

        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'amount' => 550,
            'resolved_sub_account_id' => $debitSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '事業主借',
            'amount' => 550,
            'tax_category' => null,
            'resolved_sub_account_id' => $creditSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);

        $first = app(ProposalConfirmer::class)->confirm($proposal, $user);
        $second = app(ProposalConfirmer::class)->confirm($proposal->fresh(), $user);

        $this->assertSame($first->transaction_id, $second->transaction_id);
        $this->assertDatabaseCount('transactions', 1);
    }

    #[Test]
    public function proposalを却下するとtransactionは作られずbatch完了になる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案却下テスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $user);

        $rejected = app(ProposalConfirmer::class)->reject($proposal, $user);

        $this->assertSame(TransactionProposal::STATUS_REJECTED, $rejected->status);
        $this->assertSame($user->id, $rejected->reviewed_by);
        $this->assertNotNull($rejected->reviewed_at);
        $this->assertNull($rejected->transaction_id);
        $this->assertSame(ProposalBatch::STATUS_COMPLETED, $rejected->proposalBatch->fresh()->status);
        $this->assertDatabaseCount('transactions', 0);
    }

    #[Test]
    public function 他ユーザーはproposalを承認できない(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '提案承認認可テスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $owner);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage(__('proposals.validation.business_unit_forbidden'));

        app(ProposalConfirmer::class)->confirm($proposal, $otherUser);
    }

    #[Test]
    public function actorがnullだとproposalを承認できない(): void
    {
        $owner = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '提案承認null actorテスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $owner);

        $this->expectException(AuthorizationException::class);

        app(ProposalConfirmer::class)->confirm($proposal, null);
    }

    #[Test]
    public function actorがnullだとproposalを却下できない(): void
    {
        $owner = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '提案却下null actorテスト']);
        $proposal = $this->createTransactionProposal($businessUnit, $owner);

        $this->expectException(AuthorizationException::class);

        app(ProposalConfirmer::class)->reject($proposal, null);
    }

    #[Test]
    public function 取引日に対応する会計年度がないproposalは承認できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案承認年度未解決テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $debitSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $creditSubAccount = $businessUnit->getSubAccountByName('事業主借', '事業主借');
        $proposal = $this->createTransactionProposal($businessUnit, $user, [
            'date' => '2025-12-31',
        ]);

        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'amount' => 550,
            'resolved_sub_account_id' => $debitSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '事業主借',
            'amount' => 550,
            'tax_category' => null,
            'resolved_sub_account_id' => $creditSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('proposals.validation.unresolved_fiscal_year'));

        app(ProposalConfirmer::class)->confirm($proposal, $user);
    }

    #[Test]
    public function overrideで補助科目をnullにしたproposalは承認できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案承認override null補助科目テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();
        $debitSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $creditSubAccount = $businessUnit->getSubAccountByName('事業主借', '事業主借');
        $proposal = $this->createTransactionProposal($businessUnit, $user, [
            'fiscal_year_id' => $fiscalYear->id,
        ]);

        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'amount' => 550,
            'resolved_sub_account_id' => $debitSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            'overridden_sub_account_id' => null,
            'sub_account_id_is_overridden' => true,
        ]);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '事業主借',
            'amount' => 550,
            'tax_category' => null,
            'resolved_sub_account_id' => $creditSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage(__('proposals.validation.unresolved_sub_account'));

        app(ProposalConfirmer::class)->confirm($proposal, $user);
    }

    #[Test]
    public function snapshotのinvoice_statusがunknownならset_qualification_statusを経由せず作成される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案承認unknown取引先テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();
        $debitSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $creditSubAccount = $businessUnit->getSubAccountByName('事業主借', '事業主借');
        $proposal = $this->createTransactionProposal($businessUnit, $user, [
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_snapshot' => [
                'name' => 'スナップショット取引先',
                'formal_name' => null,
                'invoice_number' => null,
                'invoice_status' => 'unknown',
            ],
        ]);

        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'amount' => 550,
            'resolved_sub_account_id' => $debitSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ]);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '事業主借',
            'amount' => 550,
            'tax_category' => null,
            'resolved_sub_account_id' => $creditSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);

        $confirmed = app(ProposalConfirmer::class)->confirm($proposal, $user);
        $counterparty = Counterparty::query()->where('name', 'スナップショット取引先')->sole();

        $this->assertSame($counterparty->id, $confirmed->transaction?->counterparty_id);
        $this->assertSame(Counterparty::QUALIFICATION_STATUS_UNKNOWN, $counterparty->qualification_status);
        $this->assertCount(1, $counterparty->qualificationEvents);
        $this->assertSame(
            Counterparty::QUALIFICATION_STATUS_UNKNOWN,
            $counterparty->qualificationEvents->sole()->qualification_status,
        );
    }

    private function createTransactionProposal(BusinessUnit $businessUnit, User $user, array $overrides = []): TransactionProposal
    {
        $batch = ProposalBatch::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'created_by' => $user->id,
            'status' => ProposalBatch::STATUS_REVIEWING,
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
            'status' => TransactionProposal::STATUS_UNREVIEWED,
        ], $overrides));
    }
}
