<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Forms\BusinessCreditCardForm;
use App\Models\CreditCard;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BusinessCreditCardFormTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function todoモードで専用フォームを表示する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用カード表示事業体']);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'title' => '事業で使うクレジットカードの登録',
            'body' => '主に事業の支払いに使っているクレジットカードがあれば登録してください。',
            'due_on' => '2026-08-20',
            'todo_type' => Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($user)
            ->test(BusinessCreditCardForm::class, ['todo' => $todo])
            ->assertSee('期限 2026-08-20')
            ->assertSee('事業で使うクレジットカードの登録')
            ->assertSee('カード会社')
            ->assertSee('Orico')
            ->assertSee('イオンカード')
            ->assertSee('楽天カード')
            ->assertSee('セゾンカード')
            ->assertSee('Mastercard')
            ->assertSee('VISA')
            ->assertSee('JCB')
            ->assertSee('カード番号の下4桁')
            ->assertSee('クレジットカードを追加')
            ->assertDontSee('削除')
            ->assertSee('登録しない')
            ->assertSee('クレジットカードを登録する')
            ->assertSee('後で追加する場合は、サイドメニューの［入出金の管理場所］から追加できます。');
    }

    #[Test]
    public function todoモードで登録するとtodoを完了する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用カード登録事業体']);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD,
            'status' => Todo::STATUS_PENDING,
        ]);

        Carbon::setTestNow('2026-08-12 13:00:00');

        try {
            Livewire::actingAs($user)
                ->test(BusinessCreditCardForm::class, ['todo' => $todo])
                ->set('inputs.credit_cards.0.issuer_key', 'orico')
                ->set('inputs.credit_cards.0.network', 'visa')
                ->set('inputs.credit_cards.0.last_four', '8765')
                ->call('submit')
                ->assertRedirect(route('dashboard'));
        } finally {
            Carbon::setTestNow();
        }

        $todo->refresh();

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertSame('2026-08-12 13:00:00', $todo->completed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('credit_cards', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
        ]);
    }

    #[Test]
    public function ページモードで登録済み名称を表示して登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'ページ表示事業体']);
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
            ->assertSee('Orico VISA (8765)')
            ->set('inputs.credit_cards.0.issuer_key', 'other')
            ->set('inputs.credit_cards.0.issuer_other', '自家用カード')
            ->set('inputs.credit_cards.0.network', 'mastercard')
            ->set('inputs.credit_cards.0.last_four', '4321')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('noticeMessage', '事業用クレジットカード を登録しました。');

        $this->assertDatabaseHas('credit_cards', [
            'business_unit_id' => $businessUnit->id,
            'name' => '自家用カード Mastercard (4321)',
            'issuer_name' => '自家用カード',
            'network' => 'mastercard',
            'last_four' => '4321',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'generic_csv_v1',
        ]);
    }

    #[Test]
    public function issuer_key_network_last_fourのバリデーションを表示する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'バリデーション事業体']);

        Livewire::actingAs($user)
            ->test(BusinessCreditCardForm::class, [
                'businessUnit' => $businessUnit,
            ])
            ->set('inputs.credit_cards.0.issuer_key', '')
            ->set('inputs.credit_cards.0.network', '')
            ->set('inputs.credit_cards.0.last_four', '12345')
            ->call('submit')
            ->assertHasErrors([
                'inputs.credit_cards.0.issuer_key',
                'inputs.credit_cards.0.network',
                'inputs.credit_cards.0.last_four',
            ]);
    }

    #[Test]
    public function other_issuerを選ぶとissuer_otherが必須になる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'その他バリデーション事業体']);

        Livewire::actingAs($user)
            ->test(BusinessCreditCardForm::class, [
                'businessUnit' => $businessUnit,
            ])
            ->set('inputs.credit_cards.0.issuer_key', 'other')
            ->set('inputs.credit_cards.0.network', 'visa')
            ->set('inputs.credit_cards.0.last_four', '1234')
            ->call('submit')
            ->assertHasErrors([
                'inputs.credit_cards.0.issuer_other',
            ]);
    }

    #[Test]
    public function 既存カードと重複する管理名はエラーになる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '重複事業体']);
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

        $this->assertSame(1, $businessUnit->creditCards()
            ->where('ownership_type', CreditCard::OWNERSHIP_TYPE_BUSINESS)
            ->where('name', 'Orico VISA (8765)')
            ->count());
    }

    #[Test]
    public function 権限のないユーザーを拒否する(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '権限確認事業体']);

        Livewire::actingAs($otherUser)
            ->test(BusinessCreditCardForm::class, [
                'businessUnit' => $businessUnit,
            ])
            ->assertForbidden();
    }
}
