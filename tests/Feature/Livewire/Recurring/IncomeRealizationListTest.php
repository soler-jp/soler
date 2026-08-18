<?php

namespace Tests\Feature\Livewire\Recurring;

use App\Livewire\Recurring\IncomeRealizationList;
use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\RecurringTransactionPlan;
use App\Models\SubAccount;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IncomeRealizationListTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 実現フォームに課税事業者向けの受取予定プレビューを表示できる(): void
    {
        Carbon::setTestNow('2026-08-08 10:00:00');

        try {
            [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2026-07-25');

            $this->actingAs($user);

            Livewire::test(IncomeRealizationList::class)
                ->assertSee('受取日・入金日')
                ->assertSee('売上金額(税込)')
                ->assertSee('税込価格で入力')
                ->assertSee('税抜+消費税で入力')
                ->assertSee('源泉徴収額')
                ->set("inputs.{$plannedTransaction->id}.amount", 110000)
                ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
                ->set("inputs.{$plannedTransaction->id}.receipt_date", '2026-08-25')
                ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
                ->assertSee('7月分のインストラクター業務委託 110,000円のうち、消費税(10%)は10,000円です。')
                ->assertSee('源泉徴収の10,210円を差し引いて99,790円が8/25にその他の預金に振り込まれる予定です。');
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 実現フォームの金額欄はamount_inputを使う(): void
    {
        [$user, $plannedTransaction] = $this->createMonthlyIncomePlannedTransaction('2026-07-25');

        $this->actingAs($user);

        Livewire::test(IncomeRealizationList::class)
            ->assertSeeHtml("wire:model.live=\"inputs.{$plannedTransaction->id}.amount\"")
            ->assertSeeHtml("wire:model.live=\"inputs.{$plannedTransaction->id}.withholding_tax_amount\"")
            ->assertSeeHtml('x-on:blur="format()"');
    }

    #[Test]
    public function plan_createdイベントを受けると空状態から一覧が更新される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '定期収入イベントテスト']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);

        $this->actingAs($user);

        $component = Livewire::test(IncomeRealizationList::class)
            ->assertSee(__('recurring_income_realizations.empty_plans'));

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'Aスポーツクラブ',
        ]);

        $depositSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $salesSubAccount = $unit->getSubAccountByName('売上高', '売上高');
        $withholdingSubAccount = $unit->getSubAccountByName('事業主貸', RecurringTransactionPlan::WITHHOLDING_SUB_ACCOUNT_NAME);

        $plan = $unit->createRecurringTransactionPlan([
            'name' => 'インストラクター業務委託',
            'interval' => 'monthly',
            'day_of_month' => 25,
            'type' => RecurringTransactionPlan::TYPE_INCOME,
            'counterparty_id' => $counterparty->id,
            'is_withholding' => true,
            'debit_sub_account_id' => $depositSubAccount->id,
            'credit_sub_account_id' => $salesSubAccount->id,
            'amount' => 100000,
            'tax_amount' => 10000,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
            'withholding_tax_amount' => 10210,
            'withholding_sub_account_id' => $withholdingSubAccount->id,
        ], $user);

        $unit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);

        $component->dispatch('plan-created')
            ->assertDontSee(__('recurring_income_realizations.empty_plans'))
            ->assertSee('Aスポーツクラブ')
            ->assertSee('インストラクター業務委託');
    }

    #[Test]
    public function 売上金額を修正するとプレビュー文も即時に切り替わる(): void
    {
        Carbon::setTestNow('2026-08-08 10:00:00');

        try {
            [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2026-07-25');

            $this->actingAs($user);

            Livewire::test(IncomeRealizationList::class)
                ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
                ->set("inputs.{$plannedTransaction->id}.receipt_date", '2026-08-25')
                ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
                ->set("inputs.{$plannedTransaction->id}.amount", 110000)
                ->assertSee('7月分のインストラクター業務委託 110,000円のうち、消費税(10%)は10,000円です。')
                ->assertSee('源泉徴収の10,210円を差し引いて99,790円が8/25にその他の預金に振り込まれる予定です。')
                ->set("inputs.{$plannedTransaction->id}.amount", 220000)
                ->assertSee('7月分のインストラクター業務委託 220,000円のうち、消費税(10%)は20,000円です。')
                ->assertSee('源泉徴収の10,210円を差し引いて209,790円が8/25にその他の預金に振り込まれる予定です。');
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 消費税率を8パーセントに切り替えるとプレビュー文も更新される(): void
    {
        Carbon::setTestNow('2026-08-08 10:00:00');

        try {
            [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2026-07-25');

            $this->actingAs($user);

            Livewire::test(IncomeRealizationList::class)
                ->set("inputs.{$plannedTransaction->id}.amount", 108000)
                ->set("inputs.{$plannedTransaction->id}.tax_option", '8')
                ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
                ->set("inputs.{$plannedTransaction->id}.receipt_date", '2026-08-25')
                ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
                ->assertSee('7月分のインストラクター業務委託 108,000円のうち、消費税(8%)は8,000円です。');
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 税抜と消費税入力モードでプレビュー文を表示できる(): void
    {
        Carbon::setTestNow('2026-08-08 10:00:00');

        try {
            [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2026-07-25');

            $this->actingAs($user);

            Livewire::test(IncomeRealizationList::class)
                ->assertSee('税抜+消費税で入力')
                ->set('inputMode', 'net_tax')
                ->set("inputs.{$plannedTransaction->id}.net_amount", 493812)
                ->set("inputs.{$plannedTransaction->id}.tax_amount", 49381)
                ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
                ->set("inputs.{$plannedTransaction->id}.receipt_date", '2026-08-25')
                ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
                ->assertSee('7月分のインストラクター業務委託の代金は、493,812円 + 消費税(10%) 49,381円の、合計543,193円です。')
                ->assertSee('源泉徴収の10,210円を差し引いて532,983円が8/25にその他の預金に振り込まれる予定です。');
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 非課税年度では税抜と消費税入力の切り替えを表示しない(): void
    {
        [$user] = $this->createMonthlyIncomePlannedTransaction('2025-01-25', isTaxable: false);

        $this->actingAs($user);

        Livewire::test(IncomeRealizationList::class)
            ->assertSee('売上金額(税込)')
            ->assertDontSee('税込価格で入力')
            ->assertDontSee('税抜+消費税で入力')
            ->assertSet('inputMode', 'gross');
    }

    #[Test]
    public function 税抜と消費税入力で税率を判定できない場合はエラーにする(): void
    {
        Carbon::setTestNow('2026-08-08 10:00:00');

        try {
            [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2026-07-25');

            $this->actingAs($user);

            Livewire::test(IncomeRealizationList::class)
                ->set('inputMode', 'net_tax')
                ->set("inputs.{$plannedTransaction->id}.net_amount", 493812)
                ->set("inputs.{$plannedTransaction->id}.tax_amount", 49383)
                ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
                ->set("inputs.{$plannedTransaction->id}.receipt_date", '2026-08-25')
                ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
                ->call('realize', $plannedTransaction->id)
                ->assertHasErrors([
                    "inputs.{$plannedTransaction->id}.tax_amount" => [
                        __('recurring_income_realizations.validation.net_tax_invalid_rate'),
                    ],
                ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 税抜と消費税入力で1円差まではプレビュー文を表示できる(): void
    {
        Carbon::setTestNow('2026-08-08 10:00:00');

        try {
            [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2026-07-25');

            $this->actingAs($user);

            Livewire::test(IncomeRealizationList::class)
                ->set('inputMode', 'net_tax')
                ->set("inputs.{$plannedTransaction->id}.net_amount", 493812)
                ->set("inputs.{$plannedTransaction->id}.tax_amount", 49382)
                ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
                ->set("inputs.{$plannedTransaction->id}.receipt_date", '2026-08-25')
                ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
                ->assertSee('7月分のインストラクター業務委託の代金は、493,812円 + 消費税(10%) 49,382円の、合計543,194円です。')
                ->assertSee('源泉徴収の10,210円を差し引いて532,984円が8/25にその他の預金に振り込まれる予定です。');
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 税抜と消費税入力で税率を判定できない場合は確認エリアに即時エラーを表示する(): void
    {
        Carbon::setTestNow('2026-08-08 10:00:00');

        try {
            [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2026-07-25');

            $this->actingAs($user);

            Livewire::test(IncomeRealizationList::class)
                ->set('inputMode', 'net_tax')
                ->set("inputs.{$plannedTransaction->id}.net_amount", 493812)
                ->set("inputs.{$plannedTransaction->id}.tax_amount", 49383)
                ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
                ->set("inputs.{$plannedTransaction->id}.receipt_date", '2026-08-25')
                ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
                ->assertSee('入力した税抜金額と消費税額は、8%/10% のどちらの明細とも一致しません。');
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 非課税年度ではinput_modeをnet_taxにしてもgrossに戻る(): void
    {
        Carbon::setTestNow('2026-08-08 10:00:00');

        try {
            [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2026-07-25', isTaxable: false);

            $this->actingAs($user);

            Livewire::test(IncomeRealizationList::class)
                ->set('inputMode', 'net_tax')
                ->set("inputs.{$plannedTransaction->id}.net_amount", 9090)
                ->set("inputs.{$plannedTransaction->id}.tax_amount", 3)
                ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
                ->set("inputs.{$plannedTransaction->id}.receipt_date", '2026-08-25')
                ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
                ->assertSet('inputMode', 'gross')
                ->assertDontSee('入力した税抜金額と消費税額は、8%/10% のどちらの明細とも一致しません。');
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 非課税年度ではinput_modeをnet_taxにしても実現時はgrossとして扱われる(): void
    {
        [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2025-01-25', isTaxable: false);

        $this->actingAs($user);

        Livewire::test(IncomeRealizationList::class)
            ->set('inputMode', 'net_tax')
            ->set("inputs.{$plannedTransaction->id}.net_amount", 100000)
            ->set("inputs.{$plannedTransaction->id}.tax_amount", 10000)
            ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
            ->set("inputs.{$plannedTransaction->id}.receipt_date", '2025-01-31')
            ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
            ->call('realize', $plannedTransaction->id)
            ->assertHasNoErrors()
            ->assertSee('定期収入を登録しました。');

        $realizedTransaction = Transaction::query()->findOrFail($plannedTransaction->id)->fresh();

        $this->assertFalse($realizedTransaction->is_planned);
        $this->assertSame('2025-01-31', $realizedTransaction->date?->toDateString());
    }

    #[Test]
    public function 非課税年度の税込入力では税率未指定でもみなし10パーセントを補完して実現できる(): void
    {
        [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2025-01-25', isTaxable: false);

        $this->actingAs($user);

        Livewire::test(IncomeRealizationList::class)
            ->set("inputs.{$plannedTransaction->id}.amount", 110000)
            ->set("inputs.{$plannedTransaction->id}.tax_option", null)
            ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
            ->set("inputs.{$plannedTransaction->id}.receipt_date", '2025-01-31')
            ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
            ->call('realize', $plannedTransaction->id)
            ->assertSee('定期収入を登録しました。');

        $realizedTransaction = Transaction::query()
            ->with('journalEntries')
            ->findOrFail($plannedTransaction->id);

        $creditEntry = $realizedTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertFalse($realizedTransaction->is_planned);
        $this->assertSame(100000, $creditEntry?->net_amount);
        $this->assertSame(10000, $creditEntry?->tax_amount);
    }

    #[Test]
    public function 実現フォームに課税事業者向けの受取済みプレビューを表示できる(): void
    {
        Carbon::setTestNow('2026-08-08 10:00:00');

        try {
            [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2026-07-25');

            $this->actingAs($user);

            Livewire::test(IncomeRealizationList::class)
                ->set("inputs.{$plannedTransaction->id}.amount", 110000)
                ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
                ->set("inputs.{$plannedTransaction->id}.receipt_date", '2026-08-05')
                ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
                ->assertSee('7月分のインストラクター業務委託 110,000円のうち、消費税(10%)は10,000円です。')
                ->assertSee('源泉徴収の10,210円を差し引いて99,790円が8/5にその他の預金に振り込まれました。');
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 実現操作で予定取引を確定できる(): void
    {
        [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2025-01-25');

        $this->actingAs($user);

        Livewire::test(IncomeRealizationList::class)
            ->set("inputs.{$plannedTransaction->id}.amount", 110000)
            ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 10210)
            ->set("inputs.{$plannedTransaction->id}.receipt_date", '2025-01-31')
            ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
            ->call('realize', $plannedTransaction->id)
            ->assertSee('定期収入を登録しました。');

        $realizedTransaction = Transaction::query()->findOrFail($plannedTransaction->id)->fresh();

        $this->assertFalse($realizedTransaction->is_planned);
        $this->assertSame('2025-01-31', $realizedTransaction->date?->toDateString());
    }

    #[Test]
    public function 税抜と消費税入力で源泉徴収額を上書きして実現できる(): void
    {
        [$user, $plannedTransaction, $depositSubAccount] = $this->createMonthlyIncomePlannedTransaction('2025-01-25');

        $this->actingAs($user);

        Livewire::test(IncomeRealizationList::class)
            ->set('inputMode', 'net_tax')
            ->set("inputs.{$plannedTransaction->id}.net_amount", 9090)
            ->set("inputs.{$plannedTransaction->id}.tax_amount", 910)
            ->set("inputs.{$plannedTransaction->id}.withholding_tax_amount", 400)
            ->set("inputs.{$plannedTransaction->id}.receipt_date", '2025-01-31')
            ->set("inputs.{$plannedTransaction->id}.receipt_sub_account_id", $depositSubAccount->id)
            ->call('realize', $plannedTransaction->id)
            ->assertSee('定期収入を登録しました。');

        $realizedTransaction = Transaction::query()
            ->with('journalEntries')
            ->findOrFail($plannedTransaction->id);

        $debitEntries = $realizedTransaction->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->values();
        $creditEntry = $realizedTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertFalse($realizedTransaction->is_planned);
        $this->assertSame(9600, $debitEntries[0]->net_amount);
        $this->assertSame(400, $debitEntries[1]->net_amount);
        $this->assertSame(9090, $creditEntry?->net_amount);
        $this->assertSame(910, $creditEntry?->tax_amount);
    }

    /**
     * @return array{0: User, 1: Transaction, 2: SubAccount}
     */
    private function createMonthlyIncomePlannedTransaction(string $plannedDate, bool $isTaxable = true): array
    {
        $plannedDateCarbon = Carbon::parse($plannedDate);

        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '定期収入UIテスト']);
        $fiscalYear = $unit->createFiscalYear((int) $plannedDateCarbon->year, $user);
        $fiscalYear->forceFill(['is_taxable' => $isTaxable])->save();

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'Aスポーツクラブ',
        ]);

        $depositSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $salesSubAccount = $unit->getSubAccountByName('売上高', '売上高');
        $withholdingSubAccount = $unit->getSubAccountByName('事業主貸', RecurringTransactionPlan::WITHHOLDING_SUB_ACCOUNT_NAME);

        $plan = $unit->createRecurringTransactionPlan([
            'name' => 'インストラクター業務委託',
            'interval' => 'monthly',
            'day_of_month' => (int) $plannedDateCarbon->day,
            'type' => RecurringTransactionPlan::TYPE_INCOME,
            'counterparty_id' => $counterparty->id,
            'is_withholding' => true,
            'debit_sub_account_id' => $depositSubAccount->id,
            'credit_sub_account_id' => $salesSubAccount->id,
            'amount' => 100000,
            'tax_amount' => $isTaxable ? 10000 : 0,
            'tax_type' => $isTaxable ? JournalEntry::TAX_TYPE_TAXABLE_SALES_10 : JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            'withholding_tax_amount' => 10210,
            'withholding_sub_account_id' => $withholdingSubAccount->id,
        ], $user);

        $plannedTransaction = $unit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user)
            ->first(fn (Transaction $transaction): bool => $transaction->date?->toDateString() === $plannedDateCarbon->toDateString());

        $this->assertNotNull($plannedTransaction);

        return [$user, $plannedTransaction, $depositSubAccount];
    }
}
