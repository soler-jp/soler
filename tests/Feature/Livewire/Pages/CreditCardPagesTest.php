<?php

namespace Tests\Feature\Livewire\Pages;

use App\Data\CreditCardLineCounterpartyOptions;
use App\Livewire\Pages\CreditCardIndex;
use App\Livewire\Pages\CreditCardShow;
use App\Models\Counterparty;
use App\Models\CounterpartyAlias;
use App\Models\CreditCard;
use App\Models\CreditCardImportBatch;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\RecurringTransactionPlan;
use App\Models\SubAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CounterpartyAliasResolver;
use App\Services\CreditCardImport\CreditCardImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreditCardPagesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 一覧ページで会計年度の月別取込状況を表示できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード一覧表示']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);
        $unit->activateFiscalYear($fiscalYear, $user);

        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->assertSee('Orico VISA (8765)')
            ->assertSee('CSV取り込み');
    }

    #[Test]
    public function 一覧ページでカードタブを切り替えると対象カードの詳細を表示できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カードタブ切替']);
        $unit->createFiscalYear(2026, $user);

        $firstCard = $unit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);
        $secondCard = $unit->createCreditCard([
            'name' => '楽天カード JCB (4321)',
            'issuer_name' => '楽天カード',
            'network' => 'jcb',
            'last_four' => '4321',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
            'parser_key' => 'rakuten_csv_v1',
            'is_active' => true,
        ], $user);

        $firstStatement = CreditCardStatement::factory()->create([
            'credit_card_id' => $firstCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
            'total_amount' => 12000,
            'imported_at' => '2026-08-05 10:30:00',
        ]);
        $secondStatement = CreditCardStatement::factory()->create([
            'credit_card_id' => $secondCard->id,
            'statement_year' => 2026,
            'statement_month' => 7,
            'total_amount' => 8000,
            'imported_at' => '2026-07-04 09:15:00',
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $firstStatement->id,
            'merchant_name' => '最初の店舗',
            'description' => '最初の明細',
            'amount' => 12000,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);
        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $secondStatement->id,
            'merchant_name' => '切替先の店舗',
            'description' => '切替先の明細',
            'amount' => 8000,
            'status' => CreditCardStatementLine::STATUS_REGISTERED,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->assertSet('selectedCreditCardId', $firstCard->id)
            ->assertSee('最初の明細')
            ->assertDontSee('切替先の明細')
            ->call('selectCreditCard', $secondCard->id)
            ->assertSet('selectedCreditCardId', $secondCard->id)
            ->assertSee('切替先の明細')
            ->assertDontSee('最初の明細')
            ->assertSee('8,000');
    }

    #[Test]
    public function 詳細ページで月タブと明細一覧を表示できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード詳細表示']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => '楽天カード JCB (4321)',
            'issuer_name' => '楽天カード',
            'network' => 'jcb',
            'last_four' => '4321',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
            'parser_key' => 'rakuten_csv_v1',
            'is_active' => true,
        ], $user);

        $august = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
            'total_amount' => 12000,
            'imported_at' => '2026-08-05 10:30:00',
        ]);
        $july = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 7,
            'total_amount' => 8000,
            'imported_at' => '2026-07-04 09:15:00',
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $august->id,
            'merchant_name' => 'テスト商店',
            'description' => '備品購入',
            'amount' => 12000,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);
        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $july->id,
            'merchant_name' => '先月の店舗',
            'description' => '交通費',
            'amount' => 8000,
            'status' => CreditCardStatementLine::STATUS_REGISTERED,
            'is_active' => true,
        ]);

        $html = Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->assertSee($fiscalYear->year.'年度')
            ->assertSee('1月')
            ->assertSee('7月')
            ->assertSee('8月')
            ->assertSee('備品購入')
            ->call('selectStatement', $july->id)
            ->assertSee('8,000')
            ->assertSee('交通費')
            ->assertDontSee('未処理')
            ->html();

        $this->assertMatchesRegularExpression('/<button[\s\S]*?disabled[\s\S]*?>\s*<span[^>]*>\s*1月\s*<\/span>[\s\S]*?<\/button>/', $html);
    }

    #[Test]
    public function 詳細ページで年度を切り替えて別年度の明細を表示できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード年度移動']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);
        $unit->activateFiscalYear($fiscalYear2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        $statement2025 = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 12,
            'total_amount' => 5000,
            'imported_at' => '2025-12-10 09:00:00',
        ]);
        $statement2026 = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
            'total_amount' => 12000,
            'imported_at' => '2026-08-05 10:30:00',
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement2025->id,
            'merchant_name' => '前年の店舗',
            'description' => 'サブスク更新',
            'amount' => 5000,
            'status' => CreditCardStatementLine::STATUS_REGISTERED,
            'is_active' => true,
        ]);
        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement2026->id,
            'merchant_name' => '今年の店舗',
            'description' => '備品購入',
            'amount' => 12000,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->assertSee('2026年度')
            ->assertSee('備品購入')
            ->assertDontSee('前年の店舗')
            ->call('selectYear', 'fiscal-year:'.$fiscalYear2025->id)
            ->assertSet('activeYearKey', 'fiscal-year:'.$fiscalYear2025->id)
            ->assertSee('2025年度')
            ->assertSee('サブスク更新')
            ->assertDontSee('備品購入')
            ->assertSee('5,000');
    }

    #[Test]
    public function 会計年度が未作成でも取込済み明細の前年へ移動できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード前年取込']);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);
        $unit->activateFiscalYear($fiscalYear2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => '楽天カード JCB (4321)',
            'issuer_name' => '楽天カード',
            'network' => 'jcb',
            'last_four' => '4321',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
            'parser_key' => 'rakuten_csv_v1',
            'is_active' => true,
        ], $user);

        $statement2025 = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 12,
            'total_amount' => 7000,
            'imported_at' => '2025-12-20 09:00:00',
        ]);
        $statement2026 = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
            'total_amount' => 12000,
            'imported_at' => '2026-08-05 10:30:00',
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement2025->id,
            'merchant_name' => '前年のみの店舗',
            'description' => '年またぎ明細',
            'amount' => 7000,
            'status' => CreditCardStatementLine::STATUS_REGISTERED,
            'is_active' => true,
        ]);
        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement2026->id,
            'merchant_name' => '今年の店舗',
            'description' => '今年の明細',
            'amount' => 12000,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->assertSee('2026年度')
            ->assertSee('今年の明細')
            ->call('selectPreviousYear')
            ->assertSet('activeYearKey', 'statement-year:2025')
            ->assertSee('2025年')
            ->assertSee('年またぎ明細')
            ->assertDontSee('今年の明細')
            ->assertSee('7,000');
    }

    #[Test]
    public function 詳細ページでcsvから月を判定して確認後に取り込める(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'CSV取込詳細']);
        $unit->createFiscalYear(2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (9876)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '9876',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        $file = UploadedFile::fake()->createWithContent('orico-visa.csv', file_get_contents(base_path('tests/Fixtures/CreditCardCsv/orico-visa.csv')));

        Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->set('uploadFile', $file)
            ->assertSet('showImportConfirmModal', true)
            ->assertSee('2026年7月')
            ->assertSee('5件')
            ->call('confirmImport')
            ->assertSet('showImportConfirmModal', false);

        $statement = CreditCardStatement::query()->firstOrFail();
        $this->assertSame(2026, $statement->statement_year);
        $this->assertSame(7, $statement->statement_month);
        $this->assertSame(5, $statement->line_count);
        $this->assertDatabaseHas('credit_card_import_batches', [
            'credit_card_statement_id' => $statement->id,
            'status' => CreditCardImportBatch::STATUS_COMPLETED,
            'row_count' => 5,
        ]);
    }

    #[Test]
    public function 過去月を取り込んだ場合も取り込んだ月の明細を開く(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'CSV取込月選択']);
        $unit->createFiscalYear(2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (9876)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '9876',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        $latestStatement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
            'total_amount' => 9999,
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $latestStatement->id,
            'merchant_name' => '最新月の店舗',
            'description' => '最新月の明細',
            'amount' => 9999,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        $file = UploadedFile::fake()->createWithContent('orico-visa.csv', file_get_contents(base_path('tests/Fixtures/CreditCardCsv/orico-visa.csv')));

        $component = Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->set('uploadFile', $file)
            ->assertSet('showImportConfirmModal', true)
            ->call('confirmImport')
            ->assertSet('showImportConfirmModal', false)
            ->assertSee('2026年度')
            ->assertSee('7月')
            ->assertDontSee('最新月の明細');

        $importedStatement = CreditCardStatement::query()
            ->where('credit_card_id', $creditCard->id)
            ->where('statement_year', 2026)
            ->where('statement_month', 7)
            ->firstOrFail();

        $component->assertSet('preferredStatementId', $importedStatement->id);

        $this->assertDatabaseHas('credit_card_import_batches', [
            'credit_card_statement_id' => $importedStatement->id,
            'status' => CreditCardImportBatch::STATUS_COMPLETED,
        ]);
    }

    #[Test]
    public function 既存月がある場合は再取込確認メッセージを表示する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'CSV再取込詳細']);
        $unit->createFiscalYear(2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => '楽天カード JCB (4321)',
            'issuer_name' => '楽天カード',
            'network' => 'jcb',
            'last_four' => '4321',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
            'parser_key' => 'rakuten_csv_v1',
            'is_active' => true,
        ], $user);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 7,
        ]);
        CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'is_active' => true,
        ]);
        CreditCardStatementLine::factory()->count(5)->create([
            'credit_card_statement_id' => $statement->id,
            'is_active' => true,
        ]);

        $file = UploadedFile::fake()->createWithContent('rakuten.csv', file_get_contents(base_path('tests/Fixtures/CreditCardCsv/rakuten.csv')));

        Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->set('uploadFile', $file)
            ->assertSet('showImportConfirmModal', true)
            ->assertSee('既存明細 5 件を置き換えます。');
    }

    #[Test]
    public function 対応外csvをアップロードした場合は500にせず入力エラーを表示する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'CSVエラー表示']);
        $unit->createFiscalYear(2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => '汎用カード',
            'issuer_name' => 'Generic',
            'network' => 'visa',
            'last_four' => '1111',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'generic_csv_v1',
            'is_active' => true,
        ], $user);

        $file = UploadedFile::fake()->createWithContent('unsupported.csv', <<<'CSV'
        foo,bar,baz
        1,2,3
        CSV);

        Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->set('uploadFile', $file)
            ->assertSet('showImportConfirmModal', false)
            ->assertSet('uploadFile', null)
            ->assertHasErrors(['uploadFile'])
            ->assertSee('このCSV形式には対応していません。カード会社の利用明細CSVを選び直してください。');
    }

    #[Test]
    public function カード設定と異なるcsv形式をアップロードした場合はparser_mismatchエラーを表示する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'CSV形式不一致表示']);
        $unit->createFiscalYear(2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        $file = UploadedFile::fake()->createWithContent('rakuten.csv', file_get_contents(base_path('tests/Fixtures/CreditCardCsv/rakuten.csv')));

        Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->set('uploadFile', $file)
            ->assertSet('showImportConfirmModal', false)
            ->assertSet('uploadFile', null)
            ->assertHasErrors(['uploadFile'])
            ->assertSee('このカードに設定されたCSV形式と一致しません。対象のカード設定とCSVを確認してください。');
    }

    #[Test]
    public function カード下4桁がcsvと異なる場合はlast_four_mismatchエラーを表示する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード下4桁不一致表示']);
        $unit->createFiscalYear(2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => 'Orico Master (1234)',
            'issuer_name' => 'Orico',
            'network' => 'mastercard',
            'last_four' => '1234',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        $file = UploadedFile::fake()->createWithContent('orico-visa.csv', file_get_contents(base_path('tests/Fixtures/CreditCardCsv/orico-visa.csv')));

        Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->set('uploadFile', $file)
            ->assertSet('showImportConfirmModal', false)
            ->assertSet('uploadFile', null)
            ->assertHasErrors(['uploadFile'])
            ->assertSee('カード番号下4桁がCSVの内容と一致しません。別のカードのCSVを取り込もうとしていないかご確認ください。');
    }

    #[Test]
    public function 決算済み取引を含む月の再取込は500にせず入力エラーを表示する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'CSV決算済み再取込表示']);
        $unit->createFiscalYear(2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (9876)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '9876',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        $csvContents = file_get_contents(base_path('tests/Fixtures/CreditCardCsv/orico-visa.csv'));
        $firstBatch = $this->app->make(CreditCardImportService::class)
            ->import($creditCard, $csvContents, 'orico-visa.csv', $user);

        $closedFiscalYear = FiscalYear::factory()->create([
            'business_unit_id' => $unit->id,
            'year' => 2025,
            'is_closed' => true,
        ]);
        $transaction = Transaction::factory()->create([
            'fiscal_year_id' => $closedFiscalYear->id,
            'credit_card_import_batch_id' => $firstBatch->id,
        ]);
        CreditCardStatementLine::query()
            ->where('credit_card_import_batch_id', $firstBatch->id)
            ->firstOrFail()
            ->forceFill([
                'transaction_id' => $transaction->id,
                'status' => CreditCardStatementLine::STATUS_REGISTERED,
            ])
            ->save();

        $file = UploadedFile::fake()->createWithContent('orico-visa.csv', $csvContents);

        Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->set('uploadFile', $file)
            ->assertSet('showImportConfirmModal', true)
            ->call('confirmImport')
            ->assertSet('showImportConfirmModal', false)
            ->assertSet('uploadFile', null)
            ->assertHasErrors(['uploadFile'])
            ->assertSee('決算済み年度で確定した取引が含まれるため、再取り込みできません。');

        $this->assertTrue($firstBatch->fresh()->is_active);
        $this->assertSame(1, CreditCardImportBatch::query()->count());
    }

    #[Test]
    public function 会計年度の期間外の明細行は経費にならない旨を表示する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード期間外']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);
        $unit->activateFiscalYear($fiscalYear, $user);

        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 1,
        ]);

        // 2025年12月の利用（2026年度の期間外）
        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'used_on' => '2025-12-28',
            'merchant_name' => '年またぎ利用',
            'description' => '年またぎ利用',
            'amount' => 1_000,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->assertSee('2026年の経費にはなりません');
    }

    #[Test]
    public function 詳細ページの行から勘定科目を選んで仕訳登録できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード行内登録']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $unit->activateFiscalYear($fiscalYear, $user);

        $cardSubAccount = $unit->getAccountByName('未払金')->subAccounts()->firstOrFail();

        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $unit->id,
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'liability_sub_account_id' => $cardSubAccount->id,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 6,
        ]);

        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'uploaded_by' => $user->id,
        ]);

        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'used_on' => '2025-06-15',
            'merchant_name' => 'AMAZON',
            'description' => 'AMAZON MARKETPLACE',
            'amount' => 3_300,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        $expenseSubAccount = $unit->getAccountByName('消耗品費')->subAccounts()->firstOrFail();

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('registerLine', $line->id)
            ->assertHasErrors('lineForms.'.$line->id.'.debit_sub_account_id')
            ->call('selectDebitSubAccount', $line->id, $expenseSubAccount->id)
            ->call('registerLine', $line->id)
            ->assertSee('Amazon')
            ->assertHasNoErrors();

        $line->refresh();
        $this->assertSame(CreditCardStatementLine::STATUS_REGISTERED, $line->status);
        $this->assertNotNull($line->transaction_id);

        $transaction = Transaction::find($line->transaction_id);
        $this->assertNotNull($transaction);
        $debit = $transaction->journalEntries->firstWhere('type', 'debit');
        $this->assertSame($expenseSubAccount->id, $debit->sub_account_id);
    }

    #[Test]
    public function 詳細ページから固定費として明細を紐付けて予定取引を確定できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード定期紐付け']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $unit->activateFiscalYear($fiscalYear, $user);

        $cardSubAccount = $unit->getAccountByName('未払金')->subAccounts()->firstOrFail();

        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $unit->id,
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'liability_sub_account_id' => $cardSubAccount->id,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 6,
        ]);

        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'uploaded_by' => $user->id,
        ]);

        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'used_on' => '2025-06-20',
            'merchant_name' => 'SAAS SUB',
            'amount' => 3_300,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        $expenseSubAccount = $unit->getAccountByName('通信費')->subAccounts()->firstOrFail();
        $depositSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $plan = $unit->createRecurringTransactionPlan([
            'name' => '月額SaaS',
            'interval' => 'monthly',
            'day_of_month' => 20,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $expenseSubAccount->id,
            'credit_sub_account_id' => $depositSubAccount->id,
            'amount' => 3_000,
        ], $user);

        $plannedTransactions = $unit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);
        $junePlanned = $plannedTransactions->first(fn ($tx) => (int) $tx->date->month === 6);
        $this->assertNotNull($junePlanned);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('selectRecurringPlannedTransaction', $line->id, $junePlanned->id)
            ->call('registerLine', $line->id)
            ->assertHasNoErrors();

        $line->refresh();
        $this->assertSame(CreditCardStatementLine::STATUS_REGISTERED, $line->status);
        $this->assertNotNull($line->transaction_id);

        $transaction = Transaction::find($line->transaction_id);
        $this->assertNotNull($transaction);
        $this->assertFalse($transaction->is_planned);
        $this->assertSame($plan->id, $transaction->recurring_transaction_plan_id);
        $this->assertSame('2025-06-20', $transaction->date->toDateString());

        $debit = $transaction->journalEntries->firstWhere('type', 'debit');
        $credit = $transaction->journalEntries->firstWhere('type', 'credit');
        $this->assertSame($expenseSubAccount->id, $debit->sub_account_id);
        $this->assertSame($cardSubAccount->id, $credit->sub_account_id);
    }

    #[Test]
    public function 固定費チップは過去月と当月と翌月をデフォルト表示し展開で全月を出す(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード定期表示']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $unit->activateFiscalYear($fiscalYear, $user);

        $cardSubAccount = $unit->getAccountByName('未払金')->subAccounts()->firstOrFail();

        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $unit->id,
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'liability_sub_account_id' => $cardSubAccount->id,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 6,
        ]);

        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'uploaded_by' => $user->id,
        ]);

        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'used_on' => '2025-06-20',
            'merchant_name' => 'SAAS SUB',
            'amount' => 3_300,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        $expenseSubAccount = $unit->getAccountByName('通信費')->subAccounts()->firstOrFail();
        $depositSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $plan = $unit->createRecurringTransactionPlan([
            'name' => '月額SaaS',
            'interval' => 'monthly',
            'day_of_month' => 20,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $expenseSubAccount->id,
            'credit_sub_account_id' => $depositSubAccount->id,
            'amount' => 3_000,
        ], $user);

        $unit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->assertSee('月額SaaS 5月分')
            ->assertSee('月額SaaS 6月分')
            ->assertSee('月額SaaS 7月分')
            ->assertDontSee('月額SaaS 8月分')
            ->assertDontSee('月額SaaS 12月分')
            ->call('toggleRecurringExpanded', $line->id)
            ->assertSee('月額SaaS 8月分')
            ->assertSee('月額SaaS 12月分');
    }

    #[Test]
    public function 詳細ページから仕入を選んで仕訳登録できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード仕入登録']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $unit->activateFiscalYear($fiscalYear, $user);

        $cardSubAccount = $unit->getAccountByName('未払金')->subAccounts()->firstOrFail();

        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $unit->id,
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'liability_sub_account_id' => $cardSubAccount->id,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 6,
        ]);

        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'uploaded_by' => $user->id,
        ]);

        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'used_on' => '2025-06-15',
            'merchant_name' => '仕入先',
            'amount' => 5_000,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        $purchaseSubAccount = $unit->defaultPurchaseSubAccount();
        $this->assertNotNull($purchaseSubAccount);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->assertSee('仕入')
            ->call('selectDebitSubAccount', $line->id, $purchaseSubAccount->id)
            ->call('registerLine', $line->id)
            ->assertHasNoErrors();

        $line->refresh();
        $transaction = Transaction::find($line->transaction_id);
        $debit = $transaction->journalEntries->firstWhere('type', 'debit');
        $this->assertSame($purchaseSubAccount->id, $debit->sub_account_id);
    }

    #[Test]
    public function 詳細ページから消費税と家事按分を指定して仕訳登録できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード消費税家事按分']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $unit->activateFiscalYear($fiscalYear, $user);
        $fiscalYear->update(['is_taxable' => true, 'is_tax_exclusive' => true]);

        $cardSubAccount = $unit->getAccountByName('未払金')->subAccounts()->firstOrFail();

        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $unit->id,
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'liability_sub_account_id' => $cardSubAccount->id,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 6,
        ]);

        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'uploaded_by' => $user->id,
        ]);

        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'used_on' => '2025-06-15',
            'merchant_name' => 'AMAZON',
            'amount' => 2_200,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        $expenseSubAccount = $unit->getAccountByName('消耗品費')->subAccounts()->firstOrFail();

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('selectDebitSubAccount', $line->id, $expenseSubAccount->id)
            ->set('lineForms.'.$line->id.'.tax_option', '8')
            ->set('lineForms.'.$line->id.'.business_ratio', 60)
            ->call('registerLine', $line->id)
            ->assertHasNoErrors();

        $line->refresh();
        $transaction = Transaction::find($line->transaction_id);
        $debit = $transaction->journalEntries->firstWhere('type', 'debit');

        $this->assertSame(JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8, $debit->tax_type);
        $this->assertSame(60, (int) $debit->business_ratio);
    }

    #[Test]
    public function 詳細ページから登録済み明細の仕訳登録を取り消せる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード行内取消']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $unit->activateFiscalYear($fiscalYear, $user);

        $cardSubAccount = $unit->getAccountByName('未払金')->subAccounts()->firstOrFail();

        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $unit->id,
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'liability_sub_account_id' => $cardSubAccount->id,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 6,
        ]);

        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'uploaded_by' => $user->id,
        ]);

        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'used_on' => '2025-06-15',
            'merchant_name' => 'AMAZON',
            'amount' => 3_300,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        $expenseSubAccount = $unit->getAccountByName('消耗品費')->subAccounts()->firstOrFail();
        $line->registerTransaction(['debit_sub_account_id' => $expenseSubAccount->id], $user);

        $this->assertSame(CreditCardStatementLine::STATUS_REGISTERED, $line->fresh()->status);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('cancelLineRegistration', $line->id)
            ->assertHasNoErrors();

        $line->refresh();
        $this->assertSame(CreditCardStatementLine::STATUS_UNREVIEWED, $line->status);
        $this->assertNull($line->transaction_id);
    }

    #[Test]
    public function 既存_cp_ボタンを選んで登録する(): void
    {
        [$user, $creditCard, $statement, $line, $expenseSubAccount] = $this->createRegisterablePageContext();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $creditCard->businessUnit->id, 'name' => 'Amazon']);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('selectExistingCounterparty', $line->id, $counterparty->id)
            ->assertSet('lineForms.'.$line->id.'.counterparty_id', $counterparty->id)
            ->assertSet('lineForms.'.$line->id.'.counterparty_candidate', '')
            ->assertSet('lineForms.'.$line->id.'.counterparty_name', '')
            ->assertSet('lineForms.'.$line->id.'.counterparty_none', false)
            ->call('selectDebitSubAccount', $line->id, $expenseSubAccount->id)
            ->call('registerLine', $line->id)
            ->assertHasNoErrors();

        $transaction = Transaction::find($line->fresh()->transaction_id);
        $this->assertSame($counterparty->id, $transaction->counterparty_id);
    }

    #[Test]
    public function parse候補ボタンを選ぶと_candidate_フィールドが埋まり_他はクリアされる(): void
    {
        [$user, $creditCard, $statement, $line, $expenseSubAccount] = $this->createRegisterablePageContext();
        $existing = Counterparty::factory()->create(['business_unit_id' => $creditCard->businessUnit->id]);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('selectExistingCounterparty', $line->id, $existing->id)
            ->call('selectParseCandidate', $line->id, 'AMAZON.CO.JP')
            ->assertSet('lineForms.'.$line->id.'.counterparty_id', null)
            ->assertSet('lineForms.'.$line->id.'.counterparty_candidate', 'AMAZON.CO.JP')
            ->assertSet('lineForms.'.$line->id.'.counterparty_name', '')
            ->assertSet('lineForms.'.$line->id.'.counterparty_none', false)
            ->call('selectDebitSubAccount', $line->id, $expenseSubAccount->id)
            ->call('registerLine', $line->id)
            ->assertHasNoErrors();

        $transaction = Transaction::find($line->fresh()->transaction_id);
        $this->assertSame('AMAZON.CO.JP', $transaction->counterparty->name);
    }

    #[Test]
    public function 自由入力で新規_cp_を作って登録する(): void
    {
        [$user, $creditCard, $statement, $line, $expenseSubAccount] = $this->createRegisterablePageContext();

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->set('lineForms.'.$line->id.'.counterparty_name', 'Amazon (新規)')
            ->call('selectDebitSubAccount', $line->id, $expenseSubAccount->id)
            ->call('registerLine', $line->id)
            ->assertHasNoErrors();

        $transaction = Transaction::find($line->fresh()->transaction_id);
        $this->assertNotNull($transaction->counterparty_id);
        $this->assertSame('Amazon (新規)', $transaction->counterparty->name);
        $this->assertSame(1, CounterpartyAlias::query()->count());
    }

    #[Test]
    public function 自由入力を触ると_他_3_フィールドがクリアされる_radio_排他(): void
    {
        [$user, $creditCard, $statement, $line] = $this->createRegisterablePageContext();
        $existing = Counterparty::factory()->create(['business_unit_id' => $creditCard->businessUnit->id]);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('selectExistingCounterparty', $line->id, $existing->id)
            ->assertSet('lineForms.'.$line->id.'.counterparty_id', $existing->id)
            ->set('lineForms.'.$line->id.'.counterparty_name', 'Amazon')
            ->assertSet('lineForms.'.$line->id.'.counterparty_id', null)
            ->assertSet('lineForms.'.$line->id.'.counterparty_candidate', '')
            ->assertSet('lineForms.'.$line->id.'.counterparty_none', false)
            ->assertSet('lineForms.'.$line->id.'.counterparty_name', 'Amazon');
    }

    #[Test]
    public function 指定しないボタンで_cp_なし登録できる(): void
    {
        [$user, $creditCard, $statement, $line, $expenseSubAccount] = $this->createRegisterablePageContext();

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('setCounterpartyNone', $line->id)
            ->assertSet('lineForms.'.$line->id.'.counterparty_none', true)
            ->call('selectDebitSubAccount', $line->id, $expenseSubAccount->id)
            ->call('registerLine', $line->id)
            ->assertHasNoErrors();

        $transaction = Transaction::find($line->fresh()->transaction_id);
        $this->assertNull($transaction->counterparty_id);
    }

    #[Test]
    public function 学習_exact_一致がある行では_ユーザーが触らなければ_その_cp_で登録される(): void
    {
        [$user, $creditCard, $statement, $line, $expenseSubAccount] = $this->createRegisterablePageContext();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $creditCard->businessUnit->id, 'name' => 'Amazon']);
        app(CounterpartyAliasResolver::class)->record(
            $counterparty,
            'rakuten_csv_v1',
            'AMAZON.CO.JP',
            null,
            $user,
        );

        // Radio フィールドを一切触らずに登録 → exact fallback が効く
        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('selectDebitSubAccount', $line->id, $expenseSubAccount->id)
            ->call('registerLine', $line->id)
            ->assertHasNoErrors();

        $transaction = Transaction::find($line->fresh()->transaction_id);
        $this->assertSame($counterparty->id, $transaction->counterparty_id);
    }

    #[Test]
    public function 学習_exact_があっても_指定しない_を選べば_cp_なし(): void
    {
        [$user, $creditCard, $statement, $line, $expenseSubAccount] = $this->createRegisterablePageContext();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $creditCard->businessUnit->id]);
        app(CounterpartyAliasResolver::class)->record($counterparty, 'rakuten_csv_v1', 'AMAZON.CO.JP', null, $user);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('setCounterpartyNone', $line->id)
            ->call('selectDebitSubAccount', $line->id, $expenseSubAccount->id)
            ->call('registerLine', $line->id);

        $transaction = Transaction::find($line->fresh()->transaction_id);
        $this->assertNull($transaction->counterparty_id);
    }

    #[Test]
    public function toggle_counterparty_expanded_で_expand_id_が_toggle_される(): void
    {
        [$user, $creditCard, $statement, $line] = $this->createRegisterablePageContext();

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id)
            ->call('toggleCounterpartyExpanded', $line->id)
            ->assertSet('expandedCounterpartyLineId', $line->id)
            ->call('toggleCounterpartyExpanded', $line->id)
            ->assertSet('expandedCounterpartyLineId', null);
    }

    #[Test]
    public function 明細ページの_list_options_dt_o_が_lines_配列に載る(): void
    {
        [$user, $creditCard, $statement, $line] = $this->createRegisterablePageContext();
        $amazon = Counterparty::factory()->create(['business_unit_id' => $creditCard->businessUnit->id, 'name' => 'Amazon']);
        Counterparty::factory()->create(['business_unit_id' => $creditCard->businessUnit->id, 'name' => 'マクドナルド']);

        $component = Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->call('selectStatement', $statement->id);

        $lines = $component->viewData('lines');
        $row = collect($lines)->firstWhere('id', $line->id);
        $this->assertNotNull($row);

        /** @var CreditCardLineCounterpartyOptions $opts */
        $opts = $row['counterparty_options'];
        $this->assertInstanceOf(CreditCardLineCounterpartyOptions::class, $opts);
        $this->assertSame('AMAZON.CO.JP', $opts->normalizedKey);
        $this->assertSame(['AMAZON.CO.JP'], $opts->parseCandidates);
        $ids = array_column($opts->relevantCounterparties, 'id');
        $this->assertContains($amazon->id, $ids);
        // マクドナルドはトークン一致しないので relevant には出ない
        $this->assertCount(1, $opts->relevantCounterparties);
    }

    /**
     * 明細ページ用の最小コンテキスト(既存の詳細ページテストと同じ土台)を作る。
     * merchant_name は Rakuten の VISA プレフィックス付きにしておくと、Suggester の
     * normalizedKey が 'AMAZON.CO.JP' に落ちるので学習と exact 一致の検証がしやすい。
     *
     * @return array{0: User, 1: CreditCard, 2: CreditCardStatement, 3: CreditCardStatementLine, 4: SubAccount}
     */
    private function createRegisterablePageContext(): array
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード取引先UIテスト']);
        $unit->createFiscalYear(2025, $user);
        $unit->createFiscalYear(2026, $user);

        $cardSubAccount = $unit->getAccountByName('未払金')->subAccounts()->firstOrFail();

        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $unit->id,
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'liability_sub_account_id' => $cardSubAccount->id,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 6,
        ]);

        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'uploaded_by' => $user->id,
            'parser_key' => 'rakuten_csv_v1',
        ]);

        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'used_on' => '2025-06-15',
            'merchant_name' => 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP',
            'description' => 'AMAZON MARKETPLACE',
            'amount' => 3_300,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        $expenseSubAccount = $unit->getAccountByName('消耗品費')->subAccounts()->firstOrFail();

        return [$user, $creditCard, $statement, $line, $expenseSubAccount];
    }
}
