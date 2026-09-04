<?php

namespace Tests\Unit;

use App\Data\CounterpartySelection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CounterpartySelectionTest extends TestCase
{
    #[Test]
    public function 空_form_からは_is_empty_の_selection_ができる(): void
    {
        $selection = CounterpartySelection::fromForm([]);

        $this->assertTrue($selection->isEmpty());
        $this->assertNull($selection->counterpartyId);
        $this->assertSame('', $selection->candidate);
        $this->assertSame('', $selection->freeName);
        $this->assertFalse($selection->none);
    }

    #[Test]
    public function form_の値を全部読み取る(): void
    {
        $selection = CounterpartySelection::fromForm([
            'counterparty_id' => 42,
            'counterparty_candidate' => 'ダイソー',
            'counterparty_name' => 'Amazon',
            'counterparty_none' => true,
        ]);

        $this->assertSame(42, $selection->counterpartyId);
        $this->assertSame('ダイソー', $selection->candidate);
        $this->assertSame('Amazon', $selection->freeName);
        $this->assertTrue($selection->none);
        $this->assertFalse($selection->isEmpty());
    }

    #[Test]
    public function 指定しない_なら_register_attrs_は_空(): void
    {
        $selection = new CounterpartySelection(counterpartyId: 5, none: true);

        $this->assertSame([], $selection->toRegisterAttrs(exactSuggestionCounterpartyId: 99));
    }

    #[Test]
    public function counterparty_id_が最優先(): void
    {
        $selection = new CounterpartySelection(counterpartyId: 5, candidate: 'X', freeName: 'Y');

        $this->assertSame(['counterparty_id' => 5], $selection->toRegisterAttrs(exactSuggestionCounterpartyId: 99));
    }

    #[Test]
    public function 自由入力が_parse_候補より優先(): void
    {
        $selection = new CounterpartySelection(candidate: 'ダイソー', freeName: 'Amazon');

        $this->assertSame(['counterparty_name' => 'Amazon'], $selection->toRegisterAttrs());
    }

    #[Test]
    public function parse_候補が使われる(): void
    {
        $selection = new CounterpartySelection(candidate: 'ダイソー');

        $this->assertSame(['counterparty_name' => 'ダイソー'], $selection->toRegisterAttrs());
    }

    #[Test]
    public function 空_selection_でも_exact_suggestion_があれば_fallback(): void
    {
        $selection = new CounterpartySelection;

        $this->assertSame(['counterparty_id' => 99], $selection->toRegisterAttrs(exactSuggestionCounterpartyId: 99));
    }

    #[Test]
    public function 空_selection_で_suggestion_なしなら_空(): void
    {
        $selection = new CounterpartySelection;

        $this->assertSame([], $selection->toRegisterAttrs());
    }

    #[Test]
    public function 自由入力は_trim_される(): void
    {
        $selection = new CounterpartySelection(freeName: '   Amazon   ');

        $this->assertSame(['counterparty_name' => 'Amazon'], $selection->toRegisterAttrs());
    }

    #[Test]
    public function 明示選択された既存_cp_は_checked(): void
    {
        $selection = new CounterpartySelection(counterpartyId: 5);

        $this->assertTrue($selection->existingCounterpartyChecked(5));
        $this->assertFalse($selection->existingCounterpartyChecked(6));
    }

    #[Test]
    public function 未選択のとき_exact_suggestion_の_cp_は_checked(): void
    {
        $selection = new CounterpartySelection;

        $this->assertTrue($selection->existingCounterpartyChecked(counterpartyId: 5, exactSuggestionCounterpartyId: 5));
        $this->assertFalse($selection->existingCounterpartyChecked(counterpartyId: 6, exactSuggestionCounterpartyId: 5));
    }

    #[Test]
    public function 他のフィールドが選択されているときは_suggestion_の_cp_も_checked_ではない(): void
    {
        $selection = new CounterpartySelection(candidate: 'Amazon');

        $this->assertFalse($selection->existingCounterpartyChecked(counterpartyId: 5, exactSuggestionCounterpartyId: 5));
    }

    #[Test]
    public function parse_候補_checked_判定(): void
    {
        $selection = new CounterpartySelection(candidate: 'ダイソー');

        $this->assertTrue($selection->parseCandidateChecked('ダイソー'));
        $this->assertTrue($selection->parseCandidateChecked('  ダイソー  '));
        $this->assertFalse($selection->parseCandidateChecked('Amazon'));
    }

    #[Test]
    public function 空文字_candidate_は_checked_にならない(): void
    {
        $selection = new CounterpartySelection(candidate: '');

        $this->assertFalse($selection->parseCandidateChecked(''));
        $this->assertFalse($selection->parseCandidateChecked('Amazon'));
    }

    #[Test]
    public function 指定しない_checked_判定(): void
    {
        $this->assertTrue((new CounterpartySelection(none: true))->noneChecked());
        $this->assertFalse((new CounterpartySelection)->noneChecked());
    }
}
