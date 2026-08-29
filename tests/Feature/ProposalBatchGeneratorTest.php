<?php

namespace Tests\Feature;

use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Services\ProposalBatchGenerator;
use App\Support\TaxCategory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProposalBatchGeneratorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 提案jsonからlayer1のproposal_batchとproposal群を生成できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案生成テスト']);

        $batch = app(ProposalBatchGenerator::class)->generate($businessUnit, $this->validPayload(), $user);

        $this->assertSame(ProposalBatch::STATUS_REVIEWING, $batch->status);
        $this->assertSame(ProposalBatch::SOURCE_TYPE_RECEIPT_LLM, $batch->source_type);
        $this->assertSame(['provider' => 'test', 'user_instruction' => '全て事業主借・消耗品費'], $batch->source_metadata);
        $this->assertSame($user->id, $batch->created_by);
        $this->assertCount(1, $batch->transactionProposals);

        $proposal = $batch->transactionProposals->first();

        $this->assertInstanceOf(TransactionProposal::class, $proposal);
        $this->assertSame(1, $proposal->line_order);
        $this->assertSame('2026-07-02', $proposal->date?->toDateString());
        $this->assertSame('ノートとペンの購入', $proposal->description);
        $this->assertSame(550, $proposal->total_amount);
        $this->assertSame('サンプル百貨店', $proposal->counterparty_snapshot['name']);
        $this->assertSame('株式会社サンプルストア', $proposal->counterparty_snapshot['formal_name']);
        $this->assertSame(TransactionProposal::STATUS_UNREVIEWED, $proposal->status);
        $this->assertNull($proposal->resolved_counterparty_id);
        $this->assertNull($proposal->receipt_metadata['change']);
        $this->assertFalse($proposal->date_is_overridden);
        $this->assertCount(2, $proposal->journalProposals);

        $debit = $proposal->journalProposals->first();
        $credit = $proposal->journalProposals->last();

        $this->assertInstanceOf(JournalProposal::class, $debit);
        $this->assertSame(JournalProposal::SIDE_DEBIT, $debit->side);
        $this->assertSame('消耗品費', $debit->account_name);
        $this->assertSame(550, $debit->amount);
        $this->assertSame(TaxCategory::TAXABLE_10, $debit->tax_category);
        $this->assertSame(
            $businessUnit->getSubAccountByName('消耗品費', '消耗品費')?->id,
            $debit->resolved_sub_account_id,
        );
        $this->assertFalse($debit->side_is_overridden);
        $this->assertSame(JournalProposal::SIDE_CREDIT, $credit->side);
        $this->assertSame('事業主借', $credit->account_name);
        $this->assertSame(550, $credit->amount);
    }

    #[Test]
    public function 売上proposal用のinvoice_llm入力元も受け付ける(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案売上生成テスト']);
        $payload = $this->validPayload();
        $payload['source']['type'] = ProposalBatch::SOURCE_TYPE_INVOICE_LLM;
        $payload['source']['metadata'] = [
            'provider' => 'chatgpt',
            'document_type' => 'invoice_pdf',
        ];
        $payload['transactions'][0]['description'] = 'HP改修';
        $payload['transactions'][0]['total_amount'] = 20000;
        $payload['transactions'][0]['entries'] = [
            [
                'side' => JournalProposal::SIDE_DEBIT,
                'account_name' => '売掛金',
                'sub_account_name' => null,
                'amount' => 20000,
                'tax_category' => null,
            ],
            [
                'side' => JournalProposal::SIDE_CREDIT,
                'account_name' => '売上高',
                'sub_account_name' => null,
                'amount' => 20000,
                'tax_category' => TaxCategory::TAXABLE_10,
            ],
        ];

        $batch = app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, $user);

        $this->assertSame(ProposalBatch::SOURCE_TYPE_INVOICE_LLM, $batch->source_type);
        $this->assertSame('invoice_pdf', $batch->source_metadata['document_type']);
        $this->assertCount(1, $batch->transactionProposals);
    }

    #[Test]
    #[Group('mysql')]
    public function 提案生成時にresolverが走りlayer2の解決値も保存される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案生成resolver連携テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'サンプル百貨店',
            'formal_name' => '株式会社サンプルストア',
            'registration_number' => null,
        ]);

        $batch = app(ProposalBatchGenerator::class)->generate($businessUnit, $this->validPayload(), $user);
        $proposal = $batch->transactionProposals->sole();
        $debit = $proposal->journalProposals->first();

        $this->assertSame($fiscalYear->id, $proposal->fiscal_year_id);
        $this->assertSame($counterparty->id, $proposal->resolved_counterparty_id);
        $this->assertSame(
            $businessUnit->getSubAccountByName('消耗品費', '消耗品費')?->id,
            $debit?->resolved_sub_account_id,
        );
        $this->assertSame(JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10, $debit?->resolved_tax_type);
    }

    #[Test]
    public function 不正なentryを含むjsonは保存せずに例外を返す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案失敗テスト']);
        $payload = $this->validPayload();
        $payload['transactions'][0]['entries'][0]['side'] = 'invalid-side';

        try {
            app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, $user);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transactions.0.entries.0.side', $exception->errors());
        }

        $this->assertDatabaseCount('proposal_batches', 0);
        $this->assertDatabaseCount('transaction_proposals', 0);
        $this->assertDatabaseCount('journal_proposals', 0);
    }

    #[Test]
    public function 他ユーザーは提案バッチを生成できない(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '提案認可テスト']);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage(__('proposals.validation.business_unit_forbidden'));

        app(ProposalBatchGenerator::class)->generate($businessUnit, $this->validPayload(), $otherUser);
    }

    #[Test]
    public function actorがnullだと提案バッチを生成できない(): void
    {
        $owner = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '提案null actorテスト']);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage(__('proposals.validation.business_unit_forbidden'));

        app(ProposalBatchGenerator::class)->generate($businessUnit, $this->validPayload(), null);
    }

    #[Test]
    public function formatが不正なjsonは保存せずに例外を返す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案formatテスト']);
        $payload = $this->validPayload();
        $payload['format'] = 'invalid-format';

        try {
            app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, $user);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('format', $exception->errors());
        }

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    #[Test]
    public function transactions件数が上限超過だと保存せずに例外を返す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案件数テスト']);
        $payload = $this->validPayload();
        $payload['transactions'] = array_fill(0, 101, $payload['transactions'][0]);

        try {
            app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, $user);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transactions', $exception->errors());
        }

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    #[Test]
    public function receipt_metadataが上限超過だと保存せずに例外を返す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案サイズテスト']);
        $payload = $this->validPayload();
        $payload['transactions'][0]['receipt_metadata']['raw_text'] = str_repeat('a', 110 * 1024);

        try {
            app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, $user);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transactions.0.receipt_metadata', $exception->errors());
        }

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    #[Test]
    public function entries件数が上限超過だと保存せずに例外を返す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案entry件数テスト']);
        $payload = $this->validPayload();
        $payload['transactions'][0]['entries'] = array_fill(0, 21, $payload['transactions'][0]['entries'][0]);

        try {
            app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, $user);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transactions.0.entries', $exception->errors());
        }

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    #[Test]
    public function 未知キーを含むjsonは保存せずに例外を返す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案未知キーテスト']);
        $payload = $this->validPayload();
        $payload['transactions'][0]['extra_field'] = 'unexpected';

        try {
            app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, $user);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transactions.0', $exception->errors());
        }

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    #[Test]
    public function 日付範囲外のjsonは保存せずに例外を返す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案日付テスト']);
        $payload = $this->validPayload();
        $payload['transactions'][0]['date'] = '1899-12-31';

        try {
            app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, $user);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transactions.0.date', $exception->errors());
        }

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    #[Test]
    public function 金額が上限超過のjsonは保存せずに例外を返す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案金額テスト']);
        $payload = $this->validPayload();
        $payload['transactions'][0]['total_amount'] = 1000000000000;

        try {
            app(ProposalBatchGenerator::class)->generate($businessUnit, $payload, $user);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transactions.0.total_amount', $exception->errors());
        }

        $this->assertDatabaseCount('proposal_batches', 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(): array
    {
        return [
            'format' => 'soler-journal-proposal',
            'version' => 1,
            'source' => [
                'type' => 'receipt_llm',
                'metadata' => [
                    'provider' => 'test',
                    'user_instruction' => '全て事業主借・消耗品費',
                ],
            ],
            'transactions' => [
                [
                    'date' => '2026-07-02',
                    'description' => 'ノートとペンの購入',
                    'counterparty' => [
                        'name' => 'サンプル百貨店',
                        'formal_name' => '株式会社サンプルストア',
                        'invoice_number' => null,
                        'invoice_status' => 'unknown',
                    ],
                    'total_amount' => 550,
                    'entries' => [
                        [
                            'side' => JournalProposal::SIDE_DEBIT,
                            'account_name' => '消耗品費',
                            'sub_account_name' => null,
                            'amount' => 550,
                            'tax_category' => TaxCategory::TAXABLE_10,
                        ],
                        [
                            'side' => JournalProposal::SIDE_CREDIT,
                            'account_name' => '事業主借',
                            'sub_account_name' => null,
                            'amount' => 550,
                            'tax_category' => null,
                        ],
                    ],
                    'tax_details' => [
                        [
                            'tax_category' => TaxCategory::TAXABLE_10,
                            'taxable_amount' => 500,
                            'tax_amount' => 50,
                        ],
                    ],
                    'line_items' => [
                        [
                            'description' => 'ノートとペン',
                            'amount' => 550,
                            'tax_category' => TaxCategory::TAXABLE_10,
                        ],
                    ],
                    'receipt_metadata' => [
                        'time' => '20:58',
                        'cash_tendered' => 550,
                        'change' => null,
                        'receipt_number' => '0046',
                    ],
                    'memo' => '全部事業経費',
                ],
            ],
        ];
    }
}
