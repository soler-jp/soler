<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Pages\ProposalWorkflow;
use App\Models\BusinessUnit;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Support\TaxCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProposalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function json投入で最初の未レビューproposalが選ばれる(): void
    {
        [$user, $businessUnit] = $this->makeReadyBusinessUnit();
        $this->actingAs($user);

        Livewire::test(ProposalWorkflow::class)
            ->set('jsonInput', json_encode($this->twoTransactionPayload(), JSON_UNESCAPED_UNICODE))
            ->call('submitJson')
            ->assertSet('activeProposalId', TransactionProposal::query()->orderBy('id')->firstOrFail()->id);

        $this->assertDatabaseCount('proposal_batches', 1);
        $this->assertDatabaseCount('transaction_proposals', 2);
    }

    #[Test]
    public function 承認イベントで次のproposalに進みバッチ完走で完了メッセージを出す(): void
    {
        [$user, $businessUnit] = $this->makeReadyBusinessUnit();
        $this->actingAs($user);

        $component = Livewire::test(ProposalWorkflow::class)
            ->set('jsonInput', json_encode($this->twoTransactionPayload(), JSON_UNESCAPED_UNICODE))
            ->call('submitJson');

        $firstId = $component->get('activeProposalId');
        TransactionProposal::query()->find($firstId)->forceFill([
            'status' => TransactionProposal::STATUS_APPROVED,
        ])->save();
        $component->dispatch('proposal-finalized', proposalId: $firstId, outcome: 'approved');

        $secondId = TransactionProposal::query()->where('id', '!=', $firstId)->firstOrFail()->id;
        $component->assertSet('activeProposalId', $secondId);

        TransactionProposal::query()->find($secondId)->forceFill([
            'status' => TransactionProposal::STATUS_REJECTED,
        ])->save();
        $component->dispatch('proposal-finalized', proposalId: $secondId, outcome: 'rejected');

        $component->assertSet('activeProposalId', null);
        $component->assertSet('flashMessage', __('proposals.workflow.messages.batch_completed'));
    }

    #[Test]
    public function 不正なjson文字列は投入エラーになる(): void
    {
        [$user] = $this->makeReadyBusinessUnit();
        $this->actingAs($user);

        Livewire::test(ProposalWorkflow::class)
            ->set('jsonInput', '{ not valid json')
            ->call('submitJson')
            ->assertSet('errorMessage', __('proposals.workflow.errors.invalid_json'))
            ->assertSet('activeBatchId', null);

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    #[Test]
    public function generatorのバリデーションエラーは画面に表示される(): void
    {
        [$user] = $this->makeReadyBusinessUnit();
        $this->actingAs($user);

        $payload = $this->twoTransactionPayload();
        $payload['transactions'][0]['entries'][0]['side'] = 'invalid-side';

        Livewire::test(ProposalWorkflow::class)
            ->set('jsonInput', json_encode($payload, JSON_UNESCAPED_UNICODE))
            ->call('submitJson')
            ->assertSet('activeBatchId', null)
            ->assertSet('errorMessage', fn ($v) => is_string($v) && $v !== '');

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    #[Test]
    public function 現在年度の範囲外の取引を含むjsonは投入できない(): void
    {
        [$user] = $this->makeReadyBusinessUnit();
        $this->actingAs($user);

        $payload = $this->twoTransactionPayload();
        $payload['transactions'][1]['date'] = '2027-01-05';

        Livewire::test(ProposalWorkflow::class)
            ->set('jsonInput', json_encode($payload, JSON_UNESCAPED_UNICODE))
            ->call('submitJson')
            ->assertSet('activeBatchId', null)
            ->assertSet('errorMessage', __('proposals.workflow.errors.date_outside_current_year', [
                'date' => '2027-01-05',
                'year' => '2026',
            ]));

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    #[Test]
    public function バッチをdiscardするとintakeに戻る(): void
    {
        [$user] = $this->makeReadyBusinessUnit();
        $this->actingAs($user);

        Livewire::test(ProposalWorkflow::class)
            ->set('jsonInput', json_encode($this->twoTransactionPayload(), JSON_UNESCAPED_UNICODE))
            ->call('submitJson')
            ->call('discardBatch')
            ->assertSet('activeBatchId', null)
            ->assertSet('activeProposalId', null);

        $this->assertDatabaseCount('proposal_batches', 1);
        $this->assertDatabaseCount('transaction_proposals', 2);
    }

    /**
     * @return array{0: User, 1: BusinessUnit}
     */
    private function makeReadyBusinessUnit(): array
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案workflowテスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $user->update(['selected_business_unit_id' => $businessUnit->id]);

        return [$user->fresh(), $businessUnit];
    }

    /**
     * @return array<string, mixed>
     */
    private function twoTransactionPayload(): array
    {
        return [
            'format' => 'soler-journal-proposal',
            'version' => 2,
            'source' => ['type' => 'receipt_llm', 'metadata' => []],
            'transactions' => [
                $this->transactionEntry('2026-07-02', 'ノートとペンの購入'),
                $this->transactionEntry('2026-07-03', '会議用の飲料水'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transactionEntry(string $date, string $description): array
    {
        return [
            'date' => $date,
            'description' => $description,
            'counterparty' => [
                'name' => 'サンプル百貨店',
                'formal_name' => '株式会社サンプル',
                'invoice_number' => null,
                'invoice_status' => 'unknown',
            ],
            'total_amount' => 550,
            'entries' => [
                [
                    'side' => 'debit',
                    'account_name' => '消耗品費',
                    'sub_account_name' => null,
                    'amount' => 550,
                    'tax_category' => TaxCategory::TAXABLE_10,
                ],
                [
                    'side' => 'credit',
                    'account_name' => '事業主借',
                    'sub_account_name' => null,
                    'amount' => 550,
                    'tax_category' => null,
                ],
            ],
            'tax_details' => [
                ['tax_category' => TaxCategory::TAXABLE_10, 'taxable_amount' => 500, 'tax_amount' => 50],
            ],
            'line_items' => [],
            'receipt_metadata' => [],
            'memo' => null,
        ];
    }
}
