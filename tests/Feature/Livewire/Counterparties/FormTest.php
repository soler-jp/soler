<?php

namespace Tests\Feature\Livewire\Counterparties;

use App\Livewire\Counterparties\Form;
use App\Models\Counterparty;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FormTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function todoモードで専用フォームを表示する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '取引先 ToDo 事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '取引先を登録する',
            'body' => '売上先や仕入先などで、よく取引する相手を登録してください。',
            'todo_type' => Todo::TODO_TYPE_WIZARD_COUNTERPARTY,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($user)
            ->test(Form::class, ['todo' => $todo])
            ->assertSee('取引先を登録する')
            ->assertSee('売上先や仕入先などで、よく取引する相手を登録してください。')
            ->assertSee(__('setup_todos.counterparty.form.description'))
            ->assertSee(__('setup_todos.counterparty.form.add_button'))
            ->assertSee(__('setup_todos.counterparty.form.skip_button'))
            ->assertSee(__('setup_todos.counterparty.form.submit_button'))
            ->assertSee(__('counterparties.fields.name'))
            ->assertSee(__('counterparties.fields.registration_number'))
            ->assertSee(__('counterparties.fields.qualification_status'))
            ->assertSee(__('counterparties.fields.notes'));
    }

    #[Test]
    public function todoモードで登録すると取引先を作成してtodoを完了する(): void
    {
        Carbon::setTestNow('2026-08-13 13:00:00');

        try {
            $user = User::factory()->create();
            $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '取引先登録事業体']);
            $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
            $todo = Todo::factory()->create([
                'business_unit_id' => $businessUnit->id,
                'fiscal_year_id' => $fiscalYear->id,
                'todo_type' => Todo::TODO_TYPE_WIZARD_COUNTERPARTY,
                'status' => Todo::STATUS_PENDING,
            ]);

            Livewire::actingAs($user)
                ->test(Form::class, ['todo' => $todo])
                ->set('inputs.counterparties.0.name', '  株式会社ソレル  ')
                ->set('inputs.counterparties.0.registration_number', ' t1234567890123 ')
                ->set('inputs.counterparties.0.qualification_status', Counterparty::QUALIFICATION_STATUS_QUALIFIED)
                ->set('inputs.counterparties.0.notes', '  毎月請求あり  ')
                ->call('submit')
                ->assertRedirect(route('dashboard'));

            $todo->refresh();

            $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
            $this->assertSame('2026-08-13 13:00:00', $todo->completed_at?->format('Y-m-d H:i:s'));
            $this->assertDatabaseHas('counterparties', [
                'business_unit_id' => $businessUnit->id,
                'name' => '株式会社ソレル',
                'registration_number' => 'T1234567890123',
                'qualification_status' => Counterparty::QUALIFICATION_STATUS_QUALIFIED,
                'notes' => '毎月請求あり',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function todoモードでスキップするとtodoを完了する(): void
    {
        Carbon::setTestNow('2026-08-13 13:00:00');

        try {
            $user = User::factory()->create();
            $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '取引先スキップ事業体']);
            $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
            $todo = Todo::factory()->create([
                'business_unit_id' => $businessUnit->id,
                'fiscal_year_id' => $fiscalYear->id,
                'todo_type' => Todo::TODO_TYPE_WIZARD_COUNTERPARTY,
                'status' => Todo::STATUS_PENDING,
            ]);

            Livewire::actingAs($user)
                ->test(Form::class, ['todo' => $todo])
                ->call('complete')
                ->assertRedirect(route('dashboard'));

            $todo->refresh();

            $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
            $this->assertSame('2026-08-13 13:00:00', $todo->completed_at?->format('Y-m-d H:i:s'));
            $this->assertDatabaseCount('counterparties', 0);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 通常ページは単一入力フォームで登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '取引先ページ事業体']);
        $businessUnit->forceFill(['current_fiscal_year_id' => null])->save();
        $businessUnit->refresh();

        Livewire::actingAs($user)
            ->test(Form::class, ['singleMode' => true])
            ->assertDontSee(__('counterparties.form.add_button'))
            ->assertDontSee(__('setup_todos.counterparty.form.skip_button'))
            ->set('inputs.counterparties.0.name', '  山田商店  ')
            ->set('inputs.counterparties.0.registration_number', '9876543210987')
            ->set('inputs.counterparties.0.qualification_status', Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED)
            ->set('inputs.counterparties.0.notes', '  週1回  ')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('noticeMessage', __('counterparties.notices.created'));

        $this->assertDatabaseHas('counterparties', [
            'business_unit_id' => $businessUnit->id,
            'name' => '山田商店',
            'registration_number' => 'T9876543210987',
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED,
            'notes' => '週1回',
        ]);
    }

    #[Test]
    public function 空の取引先名はrequiredエラーになる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'バリデーション事業体']);
        $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(Form::class)
            ->set('inputs.counterparties.0.name', '   ')
            ->call('submit')
            ->assertHasErrors(['inputs.counterparties.0.name']);
    }

    #[Test]
    public function 複数行の空の取引先名に同時にエラーを出す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '複数行バリデーション事業体']);
        $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(Form::class)
            ->set('inputs.counterparties', [
                ['name' => '   ', 'registration_number' => '', 'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN, 'notes' => ''],
                ['name' => '   ', 'registration_number' => '', 'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN, 'notes' => ''],
            ])
            ->call('submit')
            ->assertHasErrors([
                'inputs.counterparties.0.name',
                'inputs.counterparties.1.name',
            ]);
    }

    #[Test]
    public function 既存の取引先名は登録できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '重複事業体']);
        $businessUnit->createFiscalYear(2026, $user);

        Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'かぶり相手',
        ]);

        Livewire::actingAs($user)
            ->test(Form::class, ['singleMode' => true])
            ->set('inputs.counterparties.0.name', 'かぶり相手')
            ->call('submit')
            ->assertSet('errorMessage', __('counterparties.validation.name_duplicated'));

        $this->assertSame(1, $businessUnit->counterparties()->where('name', 'かぶり相手')->count());
    }

    #[Test]
    public function 登録番号は正規化されて保存される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '登録番号事業体']);
        $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(Form::class)
            ->set('inputs.counterparties.0.name', '正規化テスト')
            ->set('inputs.counterparties.0.registration_number', ' t1234567890123 ')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('counterparties', [
            'business_unit_id' => $businessUnit->id,
            'name' => '正規化テスト',
            'registration_number' => 'T1234567890123',
        ]);
    }

    #[Test]
    public function 不正な登録番号は拒否される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '不正登録番号事業体']);
        $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(Form::class)
            ->set('inputs.counterparties.0.name', '不正フォーマット')
            ->set('inputs.counterparties.0.registration_number', 'ABC123')
            ->call('submit')
            ->assertHasErrors(['inputs.counterparties.0.registration_number']);

        $this->assertSame(0, $businessUnit->counterparties()->count());
    }

    #[Test]
    public function 権限のないユーザーはtodoの取引先登録を拒否される(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '権限確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_COUNTERPARTY,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($otherUser)
            ->test(Form::class, ['todo' => $todo])
            ->assertForbidden();
    }
}
