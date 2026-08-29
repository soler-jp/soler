<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\CreditCard;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Services\BankAccountCreator;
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
    public function tax_category未指定の仕訳はout_of_scopeに解決する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver税区分未指定テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();

        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $creditEntry = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '事業主借',
            'tax_category' => null,
            'resolved_tax_type' => null,
        ]);

        app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame(
            JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            $creditEntry->fresh()->resolved_tax_type,
        );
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
    #[Group('mysql')]
    public function 登録番号が一意一致するcounterpartyを解決できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver取引先登録番号テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'サンプル文具店',
            'formal_name' => '株式会社サンプル文具',
            'registration_number' => 'T1234567890123',
        ]);
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02', [
            'name' => 'サンプル文具店',
            'formal_name' => '株式会社サンプル文具',
            'invoice_number' => 'T1234567890123',
            'invoice_status' => 'unknown',
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame($counterparty->id, $resolved->resolved_counterparty_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 登録番号が空ならnameの一意一致でcounterpartyを解決できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver取引先名テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'サンプル百貨店',
            'registration_number' => null,
        ]);
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02', [
            'name' => 'サンプル百貨店',
            'formal_name' => '株式会社サンプルストア',
            'invoice_number' => null,
            'invoice_status' => 'unknown',
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame($counterparty->id, $resolved->resolved_counterparty_id);
    }

    #[Test]
    #[Group('mysql')]
    public function nameが一致しても既存counterpartyに登録番号がある場合は自動解決しない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver取引先登録番号非対称テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'サンプル百貨店',
            'registration_number' => 'T1234567890123',
        ]);
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02', [
            'name' => 'サンプル百貨店',
            'formal_name' => '株式会社サンプルストア',
            'invoice_number' => null,
            'invoice_status' => 'unknown',
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertNull($resolved->resolved_counterparty_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 登録番号が一意一致しsnapshotのnameがnullでもcounterpartyを解決できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver取引先登録番号name無しテスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'サンプル文具店',
            'registration_number' => 'T1234567890123',
        ]);
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02', [
            'name' => null,
            'formal_name' => '株式会社サンプル文具',
            'invoice_number' => 'T1234567890123',
            'invoice_status' => 'unknown',
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame($counterparty->id, $resolved->resolved_counterparty_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 登録番号一致でもnameが矛盾する場合はcounterpartyを自動解決しない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver取引先矛盾テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'サンプル文具店',
            'registration_number' => 'T1234567890123',
        ]);
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02', [
            'name' => '別名義ストア',
            'formal_name' => '株式会社別名義ストア',
            'invoice_number' => 'T1234567890123',
            'invoice_status' => 'unknown',
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertNull($resolved->resolved_counterparty_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 不正形式のinvoice_numberがある場合はname一致でもcounterpartyを自動解決しない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver取引先不正登録番号テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'サンプル百貨店',
            'registration_number' => null,
        ]);
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02', [
            'name' => 'サンプル百貨店',
            'formal_name' => '株式会社サンプルストア',
            'invoice_number' => 'T12',
            'invoice_status' => 'unknown',
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertNull($resolved->resolved_counterparty_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 同名候補が複数ある場合はcounterpartyを自動解決しない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver取引先重複テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'サンプル百貨店',
            'registration_number' => null,
        ]);
        Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'サンプル百貨店',
            'registration_number' => 'T9999999999999',
        ]);
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02', [
            'name' => 'サンプル百貨店',
            'formal_name' => '株式会社サンプルストア',
            'invoice_number' => null,
            'invoice_status' => 'unknown',
        ]);

        $resolved = app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertNull($resolved->resolved_counterparty_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 通常の勘定科目と補助科目名でsub_accountを解決できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver補助科目通常解決テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $communicationSubAccount = $businessUnit->getSubAccountByName('通信費', '通信費');
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '通信費',
            'sub_account_name' => '通信費',
            'resolved_sub_account_id' => null,
            'tax_category' => TaxCategory::TAXABLE_10,
        ]);

        app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame($communicationSubAccount?->id, $journalProposal->fresh()->resolved_sub_account_id);
    }

    #[Test]
    #[Group('mysql')]
    public function sub_account_nameがnullなら主科目と同名の補助科目を既定候補として解決する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver補助科目既定候補テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $cashSubAccount = $businessUnit->getSubAccountByName('現金', '現金');
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '現金',
            'sub_account_name' => null,
            'resolved_sub_account_id' => null,
            'tax_category' => TaxCategory::OUT_OF_SCOPE,
        ]);

        app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame($cashSubAccount?->id, $journalProposal->fresh()->resolved_sub_account_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 銀行口座エイリアスではdisplay_name一致でsub_accountを解決できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver銀行口座aliasテスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $bankAccount = app(BankAccountCreator::class)->create(
            $businessUnit,
            'サンプル銀行',
            '運転資金口座',
            null,
            $user,
            BankAccount::OWNERSHIP_TYPE_BUSINESS,
        );
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '普通預金',
            'sub_account_name' => '運転資金口座',
            'resolved_sub_account_id' => null,
            'tax_category' => TaxCategory::OUT_OF_SCOPE,
        ]);

        app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame($bankAccount->sub_account_id, $journalProposal->fresh()->resolved_sub_account_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 銀行口座エイリアスではsub_account名一致でもsub_accountを解決できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver銀行口座名一致テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $bankAccount = app(BankAccountCreator::class)->create(
            $businessUnit,
            'サンプル銀行',
            null,
            null,
            $user,
            BankAccount::OWNERSHIP_TYPE_BUSINESS,
        );
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '普通預金',
            'sub_account_name' => 'サンプル銀行',
            'resolved_sub_account_id' => null,
            'tax_category' => TaxCategory::OUT_OF_SCOPE,
        ]);

        app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame($bankAccount->sub_account_id, $journalProposal->fresh()->resolved_sub_account_id);
    }

    #[Test]
    #[Group('mysql')]
    public function クレジットカードエイリアスではカード名から未払金の補助科目を解決できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolverカードaliasテスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $creditCard = $businessUnit->createCreditCard([
            'name' => 'サンプルビジネスカード',
            'issuer_name' => 'サンプルカード',
            'network' => 'visa',
            'last_four' => '4242',
            'ownership_type' => 'business',
            'parser_key' => 'generic_csv_v1',
        ], $user);
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '未払金',
            'sub_account_name' => 'サンプルビジネスカード',
            'resolved_sub_account_id' => null,
            'tax_category' => TaxCategory::OUT_OF_SCOPE,
        ]);

        app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertSame($creditCard->liability_sub_account_id, $journalProposal->fresh()->resolved_sub_account_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 通常経路で勘定科目が見つからない場合はsub_accountを解決しない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver補助科目未解決テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_DEBIT,
            'account_name' => '存在しない科目',
            'sub_account_name' => '存在しない補助',
            'resolved_sub_account_id' => null,
            'tax_category' => TaxCategory::OUT_OF_SCOPE,
        ]);

        app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertNull($journalProposal->fresh()->resolved_sub_account_id);
    }

    #[Test]
    #[Group('mysql')]
    public function 銀行口座エイリアスで名前が一致しない場合はsub_accountを解決しない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolver銀行口座未一致テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        app(BankAccountCreator::class)->create(
            $businessUnit,
            'サンプル銀行',
            '運転資金口座',
            null,
            $user,
            BankAccount::OWNERSHIP_TYPE_BUSINESS,
        );
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '普通預金',
            'sub_account_name' => '存在しない銀行',
            'resolved_sub_account_id' => null,
            'tax_category' => TaxCategory::OUT_OF_SCOPE,
        ]);

        app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertNull($journalProposal->fresh()->resolved_sub_account_id);
    }

    #[Test]
    #[Group('mysql')]
    public function liability_sub_account_idを持たないカード名ではsub_accountを自動解決しない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '提案resolverカード未払未設定テスト']);
        $businessUnit->createFiscalYear(2026, $user)->forceFill(['is_taxable' => true])->save();
        $businessUnit->createCreditCard([
            'name' => '家計カード',
            'issuer_name' => 'サンプルカード',
            'network' => 'visa',
            'last_four' => '1111',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
            'parser_key' => 'generic_csv_v1',
        ], $user);
        $proposal = $this->createTransactionProposal($businessUnit, $user, '2026-07-02');
        $journalProposal = JournalProposal::factory()->create([
            'transaction_proposal_id' => $proposal->id,
            'line_order' => 1,
            'side' => JournalProposal::SIDE_CREDIT,
            'account_name' => '未払金',
            'sub_account_name' => '家計カード',
            'resolved_sub_account_id' => null,
            'tax_category' => TaxCategory::OUT_OF_SCOPE,
        ]);

        app(ProposalResolver::class)->resolve($proposal, $user);

        $this->assertNull($journalProposal->fresh()->resolved_sub_account_id);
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
        ?array $counterpartySnapshot = null,
    ): TransactionProposal {
        $batch = ProposalBatch::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'created_by' => $user->id,
        ]);

        return TransactionProposal::factory()->create([
            'proposal_batch_id' => $batch->id,
            'date' => $date,
            'counterparty_snapshot' => $counterpartySnapshot ?? [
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
