<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Pages\ProposalReview;
use App\Models\BusinessUnit;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProposalReviewTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function レビュー画面はproposalとjournalの表示値を返す(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableProposal();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        $component = Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->assertOk();

        $this->assertSame('ノートとペンの購入', $component->get('transactionForm.description.value'));
        $this->assertSame('2026-07-02', $component->get('transactionForm.date.value'));
        $this->assertSame('サンプル百貨店', $component->get('transactionForm.counterparty_name.value'));
        $this->assertCount(2, $component->get('journalForms'));
    }

    #[Test]
    public function 上書きを保存して承認するとfinalizedイベントを発行する(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableProposal();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->set('transactionForm.description.is_overridden', true)
            ->set('transactionForm.description.value', '手修正した摘要')
            ->call('saveTransactionOverrides')
            ->assertSet('flashMessage', __('proposals.review.messages.saved'))
            ->call('approve')
            ->assertDispatched('proposal-finalized', proposalId: $proposal->id, outcome: 'approved');

        $this->assertSame(TransactionProposal::STATUS_APPROVED, $proposal->fresh()->status);
        $this->assertDatabaseHas('transactions', ['description' => '手修正した摘要']);
    }

    #[Test]
    public function 未解決の補助科目が残っていると承認が拒否される(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableProposal(unresolvedDebitSubAccount: true);
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->call('approve')
            ->assertNotDispatched('proposal-finalized')
            ->assertSet('errorMessage', __('proposals.validation.unresolved_sub_account'));

        $this->assertSame(TransactionProposal::STATUS_UNREVIEWED, $proposal->fresh()->status);
    }

    #[Test]
    public function 却下すると却下用のfinalizedイベントを発行する(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableProposal();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->call('reject')
            ->assertDispatched('proposal-finalized', proposalId: $proposal->id, outcome: 'rejected');

        $this->assertSame(TransactionProposal::STATUS_REJECTED, $proposal->fresh()->status);
    }

    /**
     * @return array{0: User, 1: BusinessUnit, 2: TransactionProposal}
     */
    private function makeReviewableProposal(bool $unresolvedDebitSubAccount = false): array
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案reviewUIテスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();

        $debitSubAccount = $businessUnit->getSubAccountByName('消耗品費', '消耗品費');
        $creditSubAccount = $businessUnit->getSubAccountByName('事業主借', '事業主借');

        $batch = ProposalBatch::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'created_by' => $user->id,
            'status' => ProposalBatch::STATUS_REVIEWING,
        ]);
        $proposal = TransactionProposal::factory()->create([
            'proposal_batch_id' => $batch->id,
            'fiscal_year_id' => $fiscalYear->id,
            'date' => '2026-07-02',
            'description' => 'ノートとペンの購入',
            'counterparty_snapshot' => [
                'name' => 'サンプル百貨店',
                'formal_name' => '株式会社サンプルストア',
                'invoice_number' => null,
                'invoice_status' => 'unknown',
            ],
            'receipt_metadata' => [],
            'tax_details' => [],
            'line_items' => [],
            'status' => TransactionProposal::STATUS_UNREVIEWED,
        ]);

        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '消耗品費',
            'amount' => 550,
            'resolved_sub_account_id' => $unresolvedDebitSubAccount ? null : $debitSubAccount?->id,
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

        return [$user, $businessUnit, $proposal];
    }
}
