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
    public function 未保存の修正を含めてそのまま登録できる(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableProposal();
        $replacementSubAccount = $businessUnit->getSubAccountByName('通信費', '通信費');
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->set('transactionForm.description.is_overridden', true)
            ->set('transactionForm.description.value', '保存せずそのまま登録する摘要')
            ->set('journalForms.'.$proposal->journalProposals()->orderBy('line_order')->firstOrFail()->id.'.sub_account_id.is_overridden', true)
            ->set('journalForms.'.$proposal->journalProposals()->orderBy('line_order')->firstOrFail()->id.'.sub_account_id.value', $replacementSubAccount?->id)
            ->call('approve')
            ->assertDispatched('proposal-finalized', proposalId: $proposal->id, outcome: 'approved');

        $this->assertDatabaseHas('transactions', ['description' => '保存せずそのまま登録する摘要']);
        $this->assertDatabaseHas('journal_entries', ['sub_account_id' => $replacementSubAccount?->id]);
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

    #[Test]
    public function 売上proposalは売上専用の簡略化_u_iを表示する(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableRevenueProposal();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->assertSee(__('proposals.review.journal_categories.revenue'))
            ->assertSee(__('proposals.review.labels.gross_amount'))
            ->assertSee(__('proposals.review.labels.receipt_sub_account_id'))
            ->assertSee(__('proposals.review.labels.tax_type'))
            ->assertSee('7月分の請求')
            ->assertDontSee(__('proposals.review.labels.side'));
    }

    #[Test]
    public function 売上proposalでは修正用チェックボックス文言を表示しない(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableRevenueProposal();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->assertDontSee(__('proposals.review.labels.override_toggle'));
    }

    #[Test]
    public function 売上補助科目が未解決でも売上専用_u_iを表示する(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableRevenueProposal(resolveRevenueSubAccount: false);
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->assertSee(__('proposals.review.labels.gross_amount'))
            ->assertSee(__('proposals.review.labels.receipt_sub_account_id'))
            ->assertDontSee(__('proposals.review.labels.side'))
            ->assertDontSee(__('proposals.review.labels.sub_account_id'));
    }

    #[Test]
    public function creditのみの売上proposalでも売上専用_u_iを表示できる(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableCreditOnlyRevenueProposal();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        $component = Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->assertSee(__('proposals.review.labels.gross_amount'))
            ->assertSee(__('proposals.review.labels.receipt_sub_account_id'))
            ->assertDontSee(__('proposals.review.labels.side'))
            ->assertDontSee(__('proposals.review.labels.sub_account_id'));

        $this->assertCount(2, $component->get('journalForms'));
        $this->assertSame(2, $proposal->fresh()->journalProposals()->count());
    }

    #[Test]
    public function 取引先情報ありのproposalは紐づけか新規登録かを選べる(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableProposal();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->assertDontSee(__('proposals.review.counterparty_presence.has_information'))
            ->assertDontSee(__('proposals.review.counterparty_states.create_new'))
            ->assertSee(__('proposals.review.counterparty_modes.match_existing'))
            ->assertSee(__('proposals.review.counterparty_modes.register_new'));
    }

    #[Test]
    public function 取引先情報なしのproposalは既存選択か新規入力かを選べる(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableProposalWithoutCounterpartyInformation();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->assertDontSee(__('proposals.review.counterparty_presence.no_information'))
            ->assertSee(__('proposals.review.counterparty_modes.select_existing'))
            ->assertSee(__('proposals.review.counterparty_modes.input_new'));
    }

    #[Test]
    public function 売上proposalの新規取引先入力は名前系だけを表示する(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableRevenueProposal();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->set('counterpartyResolutionMode', 'new')
            ->assertSee(__('proposals.review.labels.counterparty_name'))
            ->assertSee(__('proposals.review.labels.counterparty_formal_name'))
            ->assertDontSee(__('proposals.review.labels.counterparty_invoice_number'))
            ->assertDontSee(__('proposals.review.labels.counterparty_invoice_status'));
    }

    #[Test]
    public function 売上proposalのフォーム変更は自動でoverride扱いになりリセットできる(): void
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableRevenueProposal();
        $this->actingAs($user);
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        $creditJournalId = $proposal->journalProposals()->where('side', JournalProposal::SIDE_CREDIT)->value('id');
        $debitJournalId = $proposal->journalProposals()->where('side', JournalProposal::SIDE_DEBIT)->value('id');

        Livewire::test(ProposalReview::class, ['proposal' => $proposal])
            ->set('transactionForm.description.value', '8月分の請求')
            ->assertSet('transactionForm.description.is_overridden', true)
            ->assertSee(__('proposals.review.labels.changed'))
            ->set('journalForms.'.$creditJournalId.'.amount.value', 2200)
            ->assertSet('journalForms.'.$creditJournalId.'.amount.is_overridden', true)
            ->assertSet('journalForms.'.$debitJournalId.'.amount.is_overridden', true)
            ->call('resetRevenueTransactionField', 'description')
            ->assertSet('transactionForm.description.value', '7月分の請求')
            ->assertSet('transactionForm.description.is_overridden', false)
            ->call('resetRevenueJournalField', $creditJournalId, 'amount')
            ->assertSet('journalForms.'.$creditJournalId.'.amount.value', 1100)
            ->assertSet('journalForms.'.$creditJournalId.'.amount.is_overridden', false)
            ->assertSet('journalForms.'.$debitJournalId.'.amount.value', 1100)
            ->assertSet('journalForms.'.$debitJournalId.'.amount.is_overridden', false);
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

    /**
     * @return array{0: User, 1: BusinessUnit, 2: TransactionProposal}
     */
    private function makeReviewableRevenueProposal(bool $resolveRevenueSubAccount = true): array
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review売上UIテスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();

        $receiptSubAccount = $businessUnit->getSubAccountByName('現金', '現金');
        $revenueSubAccount = $businessUnit->defaultRevenueSubAccount();

        $batch = ProposalBatch::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'created_by' => $user->id,
            'status' => ProposalBatch::STATUS_REVIEWING,
        ]);
        $proposal = TransactionProposal::factory()->create([
            'proposal_batch_id' => $batch->id,
            'fiscal_year_id' => $fiscalYear->id,
            'date' => '2026-07-02',
            'description' => '7月分の請求',
            'counterparty_snapshot' => [
                'name' => 'サンプル商事',
                'formal_name' => '株式会社サンプル商事',
                'invoice_number' => null,
                'invoice_status' => 'registered',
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
            'account_name' => '現金',
            'amount' => 1100,
            'resolved_sub_account_id' => $receiptSubAccount?->id,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);
        JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 2,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '売上高',
            'amount' => 1100,
            'resolved_sub_account_id' => $resolveRevenueSubAccount ? $revenueSubAccount?->id : null,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
        ]);

        return [$user, $businessUnit, $proposal];
    }

    /**
     * @return array{0: User, 1: BusinessUnit, 2: TransactionProposal}
     */
    private function makeReviewableProposalWithoutCounterpartyInformation(): array
    {
        [$user, $businessUnit, $proposal] = $this->makeReviewableProposal();

        $proposal->forceFill([
            'counterparty_snapshot' => [],
            'resolved_counterparty_id' => null,
            'overridden_counterparty_name' => null,
            'overridden_counterparty_formal_name' => null,
            'overridden_counterparty_invoice_number' => null,
            'overridden_counterparty_invoice_status' => null,
            'counterparty_name_is_overridden' => false,
            'counterparty_formal_name_is_overridden' => false,
            'counterparty_invoice_number_is_overridden' => false,
            'counterparty_invoice_status_is_overridden' => false,
            'counterparty_id_is_overridden' => false,
        ])->save();

        return [$user, $businessUnit, $proposal->fresh()];
    }

    /**
     * @return array{0: User, 1: BusinessUnit, 2: TransactionProposal}
     */
    private function makeReviewableCreditOnlyRevenueProposal(): array
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案review売上片側UIテスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();

        $batch = ProposalBatch::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'created_by' => $user->id,
            'status' => ProposalBatch::STATUS_REVIEWING,
        ]);
        $proposal = TransactionProposal::factory()->create([
            'proposal_batch_id' => $batch->id,
            'fiscal_year_id' => $fiscalYear->id,
            'date' => '2026-08-28',
            'description' => '特別ページ対応',
            'counterparty_snapshot' => [
                'name' => 'aaa株式会社',
                'formal_name' => 'aaa株式会社',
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
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '売上高',
            'amount' => 20000,
            'resolved_sub_account_id' => null,
            'resolved_tax_type' => JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
        ]);

        return [$user, $businessUnit, $proposal];
    }
}
