<?php

namespace Tests\Feature\Livewire\Pages;

use App\Livewire\Forms\BusinessBankAccountForm;
use App\Livewire\Forms\BusinessCreditCardForm;
use App\Livewire\Forms\CashOnHandForm;
use App\Livewire\Forms\PrivateBankAccountForm;
use App\Livewire\Forms\PrivateCashForm;
use App\Livewire\Forms\PrivateCreditCardForm;
use App\Livewire\Pages\PaymentLocationIndex;
use App\Models\BankAccount;
use App\Models\CreditCard;
use App\Models\User;
use App\Services\BankAccountCreator;
use App\Services\PrivateBankAccountRegistrationService;
use App\Services\PrivateCashRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PaymentLocationIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 入出金の場所ページが表示される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '入出金先テスト']);
        $businessUnit->createFiscalYear(2026, $user);

        $this->actingAs($user)
            ->get(route('payment-locations.index'))
            ->assertOk()
            ->assertSee('入出金の場所')
            ->assertSeeLivewire(PaymentLocationIndex::class)
            ->assertSeeLivewire(BusinessCreditCardForm::class)
            ->assertSeeLivewire(PrivateCreditCardForm::class);
    }

    #[Test]
    public function 表示順が事業用のあとにプライベートになる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '並び順テスト']);
        $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(PaymentLocationIndex::class)
            ->assertSeeInOrder([
                '事業用の銀行口座',
                '事業用の現金',
                '事業用のクレジットカード',
                'プライベートの銀行口座',
                'プライベートの現金',
                'プライベートのクレジットカード',
            ]);
    }

    #[Test]
    public function 六種類の入出金の場所を登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '入出金先テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(CashOnHandForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.cash_accounts.0.label', 'レジ現金')
            ->set('inputs.cash_accounts.0.opening_balance', 50000)
            ->call('submit')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(BusinessCreditCardForm::class, [
                'businessUnit' => $businessUnit,
            ])
            ->set('inputs.credit_cards.0.issuer_key', 'orico')
            ->set('inputs.credit_cards.0.network', 'visa')
            ->set('inputs.credit_cards.0.last_four', '8765')
            ->call('submit')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(PrivateCreditCardForm::class, [
                'businessUnit' => $businessUnit,
            ])
            ->set('inputs.credit_cards.0.issuer_key', 'rakuten')
            ->set('inputs.credit_cards.0.network', 'mastercard')
            ->set('inputs.credit_cards.0.last_four', '4321')
            ->call('submit')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(BusinessBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.bank_accounts.0.label', '事業用メイン口座')
            ->set('inputs.bank_accounts.0.opening_balance', 150000)
            ->call('submit')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(PrivateBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.bank_accounts.0.label', '家計口座(1234)')
            ->call('submit')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(PrivateCashForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.cash_accounts.0.label', '普段の財布')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => '事業用メイン口座',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_BUSINESS,
        ]);
        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => '家計口座(1234)',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_PERSONAL,
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $businessUnit->getAccountByName('現金')?->id,
            'name' => 'レジ現金',
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $businessUnit->getAccountByName('事業主借')?->id,
            'name' => '普段の財布',
        ]);
        $this->assertDatabaseHas('credit_cards', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'Orico VISA (8765)',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
        ]);
        $this->assertDatabaseHas('credit_cards', [
            'business_unit_id' => $businessUnit->id,
            'name' => '楽天カード Mastercard (4321)',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
        ]);
        $this->assertDatabaseHas('transactions', [
            'fiscal_year_id' => $fiscalYear->id,
            'is_opening_entry' => true,
        ]);
    }

    #[Test]
    public function 登録済み名称を一覧で確認できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '一覧テスト']);
        $businessUnit->createFiscalYear(2026, $user);

        app(BankAccountCreator::class)->create($businessUnit, '事業口座A', null, null, $user);
        app(PrivateBankAccountRegistrationService::class)->register($businessUnit, [
            ['label' => '家計口座B'],
        ], $user);
        $businessUnit->getAccountByName('現金')?->addCustomSubAccount('売場レジ', $user);
        app(PrivateCashRegistrationService::class)->register($businessUnit, [
            ['label' => '自宅の財布'],
        ], $user);
        $businessUnit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);
        $businessUnit->createCreditCard([
            'name' => '楽天カード JCB (4321)',
            'issuer_name' => '楽天カード',
            'network' => 'jcb',
            'last_four' => '4321',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
            'parser_key' => 'rakuten_csv_v1',
            'is_active' => true,
        ], $user);

        Livewire::actingAs($user)
            ->test(PaymentLocationIndex::class)
            ->assertSee('事業口座A')
            ->assertSee('家計口座B')
            ->assertSee('売場レジ')
            ->assertSee('自宅の財布')
            ->assertSee('Orico VISA (8765)')
            ->assertSee('楽天カード JCB (4321)');

        $this->actingAs($user)
            ->get(route('payment-locations.index'))
            ->assertSee('事業口座A')
            ->assertSee('Orico VISA (8765)');
    }

    #[Test]
    public function business_bankセクションは専用livewireコンポーネントを描画する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'business bank section test']);
        $businessUnit->createFiscalYear(2026, $user);

        $this->actingAs($user)
            ->get(route('payment-locations.index'))
            ->assertOk()
            ->assertSeeLivewire(BusinessBankAccountForm::class);
    }

    #[Test]
    public function business_cashセクションは専用livewireコンポーネントを描画する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'business cash section test']);
        $businessUnit->createFiscalYear(2026, $user);

        $this->actingAs($user)
            ->get(route('payment-locations.index'))
            ->assertOk()
            ->assertSeeLivewire(CashOnHandForm::class);
    }

    #[Test]
    public function private_cashセクションは専用livewireコンポーネントを描画する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'private cash section test']);
        $businessUnit->createFiscalYear(2026, $user);

        $this->actingAs($user)
            ->get(route('payment-locations.index'))
            ->assertOk()
            ->assertSeeLivewire(PrivateCashForm::class);
    }

    #[Test]
    public function private_credit_cardセクションは専用livewireコンポーネントを描画する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'private credit card section test']);
        $businessUnit->createFiscalYear(2026, $user);

        $this->actingAs($user)
            ->get(route('payment-locations.index'))
            ->assertOk()
            ->assertSeeLivewire(PrivateCreditCardForm::class);
    }

    #[Test]
    public function business_credit_cardセクションは専用livewireコンポーネントを描画する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'business credit card section test']);
        $businessUnit->createFiscalYear(2026, $user);

        $this->actingAs($user)
            ->get(route('payment-locations.index'))
            ->assertOk()
            ->assertSeeLivewire(BusinessCreditCardForm::class);
    }

    #[Test]
    public function 既存カードと重複する管理名はエラーになる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '重複テスト']);
        $businessUnit->createFiscalYear(2026, $user);
        $businessUnit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        Livewire::actingAs($user)
            ->test(BusinessCreditCardForm::class, [
                'businessUnit' => $businessUnit,
            ])
            ->set('inputs.credit_cards.0.issuer_key', 'orico')
            ->set('inputs.credit_cards.0.network', 'visa')
            ->set('inputs.credit_cards.0.last_four', '8765')
            ->call('submit')
            ->assertHasErrors([
                'inputs.credit_cards.0.last_four',
            ]);
    }
}
