<?php

namespace Tests\Feature;

use App\Livewire\Counterparties\Form;
use App\Livewire\Forms\BusinessBankAccountForm;
use App\Livewire\Forms\BusinessCreditCardForm;
use App\Livewire\Forms\CashOnHandForm;
use App\Livewire\Forms\PrivateBankAccountForm;
use App\Livewire\Forms\PrivateCashForm;
use App\Livewire\Forms\PrivateCreditCardForm;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PortalControllerTodoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function business_bank_todoがdashboardで専用livewireコンポーネントとして表示される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'ToDo 表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '事業用銀行口座の登録',
            'todo_type' => Todo::TODO_TYPE_WIZARD_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('先に進める準備')
            ->assertSee('事業用銀行口座の登録')
            ->assertSeeLivewire(BusinessBankAccountForm::class);
    }

    #[Test]
    public function private_bank_todoがdashboardで専用livewireコンポーネントとして表示される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベートToDo表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => 'プライベート中心の口座の登録',
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('プライベート中心の口座の登録')
            ->assertSeeLivewire(PrivateBankAccountForm::class);
    }

    #[Test]
    public function counterparty_todoがdashboardで専用livewireコンポーネントとして表示される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '取引先ToDo表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '取引先を登録する',
            'todo_type' => Todo::TODO_TYPE_WIZARD_COUNTERPARTY,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('取引先を登録する')
            ->assertSeeLivewire(Form::class);
    }

    #[Test]
    public function private_cash_todoがdashboardで専用livewireコンポーネントとして表示される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金ToDo表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => 'プライベート現金の登録',
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('プライベート現金の登録')
            ->assertSeeLivewire(PrivateCashForm::class);
    }

    #[Test]
    public function private_credit_card_todoがdashboardで専用livewireコンポーネントとして表示される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベートカードToDo表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '個人用クレジットカードの登録',
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CREDIT_CARD,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('個人用クレジットカードの登録')
            ->assertSeeLivewire(PrivateCreditCardForm::class);
    }

    #[Test]
    public function business_credit_card_todoがdashboardで専用livewireコンポーネントとして表示される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用カードToDo表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '事業で使うクレジットカードの登録',
            'todo_type' => Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('事業で使うクレジットカードの登録')
            ->assertSeeLivewire(BusinessCreditCardForm::class);
    }

    #[Test]
    public function cash_on_hand_todoがdashboardで専用livewireコンポーネントとして表示される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用現金ToDo表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '事業用現金の管理場所を登録する',
            'todo_type' => Todo::TODO_TYPE_WIZARD_CASH_ON_HAND,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('事業用現金の管理場所を登録する')
            ->assertSeeLivewire(CashOnHandForm::class);
    }
}
