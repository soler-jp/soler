<?php

namespace Tests\Feature;

use App\Models\Counterparty;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CounterpartyTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function factoryで_counterpartyを作成できる()
    {
        $counterparty = Counterparty::factory()->create([
            'formal_name' => '株式会社ABC商店',
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_QUALIFIED,
        ]);

        $this->assertDatabaseHas('counterparties', [
            'id' => $counterparty->id,
            'name' => $counterparty->name,
            'formal_name' => '株式会社ABC商店',
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_QUALIFIED,
        ]);

        $this->assertDatabaseHas('counterparty_qualification_events', [
            'counterparty_id' => $counterparty->id,
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_QUALIFIED,
        ]);
    }

    #[Test]
    public function qualification_statusが未指定ならunknownになる()
    {
        $counterparty = Counterparty::factory()->create();

        $this->assertSame(Counterparty::QUALIFICATION_STATUS_UNKNOWN, $counterparty->qualification_status);

        $this->assertDatabaseHas('counterparties', [
            'id' => $counterparty->id,
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN,
        ]);

        $this->assertDatabaseHas('counterparty_qualification_events', [
            'counterparty_id' => $counterparty->id,
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN,
        ]);
    }

    #[Test]
    public function business_unitにcounterpartyを紐づけられる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引先テスト事業体']);

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'ABC商店',
        ]);

        $this->assertTrue($counterparty->businessUnit->is($unit));
        $this->assertTrue($unit->counterparties->contains($counterparty));
    }

    #[Test]
    public function transactionからcounterpartyを参照できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引先テスト事業体']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'XYZストア',
        ]);

        $transaction = Transaction::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_id' => $counterparty->id,
        ]);

        $this->assertTrue($transaction->counterparty->is($counterparty));
    }

    #[Test]
    public function business_unit経由でformal_name付きのcounterpartyを作成できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引先テスト事業体']);

        $counterparty = $unit->createCounterparty([
            'name' => 'ABC商店',
            'formal_name' => '  株式会社ABC商店  ',
        ], $user);

        $this->assertSame('株式会社ABC商店', $counterparty->formal_name);

        $this->assertDatabaseHas('counterparties', [
            'id' => $counterparty->id,
            'formal_name' => '株式会社ABC商店',
        ]);
    }

    #[Test]
    public function qualification_statusの変更履歴を記録できる()
    {
        Carbon::setTestNow(Carbon::parse('2026-01-04 09:00:00'));

        try {
            $user = User::factory()->create();
            $counterparty = $this->createCounterpartyForUser($user);

            Carbon::setTestNow(Carbon::parse('2026-01-10 09:00:00'));
            $counterparty->setQualificationStatus(
                Counterparty::QUALIFICATION_STATUS_QUALIFIED,
                $user,
                Carbon::parse('2026-01-10 00:00:00'),
            );

            Carbon::setTestNow(Carbon::parse('2026-10-01 09:00:00'));
            $counterparty->setQualificationStatus(
                Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED,
                $user,
                Carbon::parse('2026-10-01 00:00:00'),
            );

            $counterparty->refresh();

            $events = $counterparty->qualificationEvents()
                ->orderBy('recorded_at')
                ->orderBy('id')
                ->get();

            $this->assertCount(3, $events);
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_UNKNOWN, $events->first()->qualification_status);
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $events->get(1)->qualification_status);
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED, $events->last()->qualification_status);
            $this->assertSame('2026-01-10', $events->get(1)->effective_from->toDateString());
            $this->assertSame('2026-10-01', $events->last()->effective_from->toDateString());

            $this->assertSame(
                Counterparty::QUALIFICATION_STATUS_QUALIFIED,
                $counterparty->qualificationStatusAt(Carbon::parse('2026-01-01 00:00:00')),
            );
            $this->assertSame(
                Counterparty::QUALIFICATION_STATUS_QUALIFIED,
                $counterparty->qualificationStatusAt(Carbon::parse('2026-01-03 00:00:00')),
            );
            $this->assertSame(
                Counterparty::QUALIFICATION_STATUS_QUALIFIED,
                $counterparty->qualificationStatusAt(Carbon::parse('2026-01-08 00:00:00')),
            );
            $this->assertSame(
                Counterparty::QUALIFICATION_STATUS_QUALIFIED,
                $counterparty->qualificationStatusAt(Carbon::parse('2026-01-10 00:00:00')),
            );
            $this->assertSame(
                Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED,
                $counterparty->qualificationStatusAt(Carbon::parse('2026-10-31 00:00:00')),
            );
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED, $counterparty->qualification_status);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    #[TestWith([Counterparty::QUALIFICATION_STATUS_QUALIFIED])]
    #[TestWith([Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED])]
    public function qualification_statusが1月3日に登録された状態はそれ以前にも適用される(string $qualificationStatus)
    {
        Carbon::setTestNow(Carbon::parse('2026-01-03 09:00:00'));

        try {
            $user = User::factory()->create();
            $counterparty = $this->createCounterpartyForUser($user);

            $counterparty->setQualificationStatus(
                $qualificationStatus,
                $user,
                Carbon::parse('2026-01-03 00:00:00'),
            );

            $this->assertSame(
                $qualificationStatus,
                $counterparty->qualificationStatusAt(Carbon::parse('2026-01-01 00:00:00')),
            );
            $this->assertSame(
                $qualificationStatus,
                $counterparty->qualificationStatusAt(Carbon::parse('2026-01-03 00:00:00')),
            );
            $this->assertSame(
                $qualificationStatus,
                $counterparty->qualificationStatusAt(Carbon::parse('2026-01-08 00:00:00')),
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function qualification_status履歴をまとめて置き換えられる(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-25 09:00:00'));

        try {
            $user = User::factory()->create();
            $counterparty = $this->createCounterpartyForUser($user, [
                'qualification_status' => Counterparty::QUALIFICATION_STATUS_QUALIFIED,
            ]);

            $counterparty->replaceQualificationHistory([
                [
                    'qualification_status' => Counterparty::QUALIFICATION_STATUS_QUALIFIED,
                    'effective_from' => Carbon::parse('2026-01-01 00:00:00'),
                ],
                [
                    'qualification_status' => Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED,
                    'effective_from' => Carbon::parse('2026-10-01 00:00:00'),
                ],
            ], $user);

            $counterparty->refresh();

            $events = $counterparty->qualificationEvents()
                ->where('qualification_status', '!=', Counterparty::QUALIFICATION_STATUS_UNKNOWN)
                ->orderBy('effective_from')
                ->get();

            $this->assertSame(Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED, $counterparty->qualification_status);
            $this->assertCount(2, $events);
            $this->assertSame('2026-01-01', $events->get(0)?->effective_from->toDateString());
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $events->get(0)?->qualification_status);
            $this->assertSame('2026-10-01', $events->get(1)?->effective_from->toDateString());
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED, $events->get(1)?->qualification_status);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function unknownには変更できない()
    {
        $user = User::factory()->create();
        $counterparty = $this->createCounterpartyForUser($user, [
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_QUALIFIED,
        ]);

        try {
            $counterparty->setQualificationStatus(Counterparty::QUALIFICATION_STATUS_UNKNOWN, $user);

            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('unknown には変更できません。', $exception->getMessage());
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $counterparty->refresh()->qualification_status);
            $this->assertCount(1, $counterparty->qualificationEvents);
        }
    }

    #[Test]
    public function 他ユーザーはqualification_statusを変更できない()
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $counterparty = $this->createCounterpartyForUser($user);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この取引先の適格判定状態を変更する権限がありません。');

        $counterparty->setQualificationStatus(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $otherUser);
    }

    #[Test]
    #[TestWith([null, null])]
    #[TestWith(['', null])]
    #[TestWith(['   ', null])]
    #[TestWith(['T1234567890123', 'T1234567890123'])]
    #[TestWith(['1234567890123', 'T1234567890123'])]
    #[TestWith(['t1234567890123', 'T1234567890123'])]
    #[TestWith(['T 1234 567 890 123', 'T1234567890123'])]
    #[TestWith(["\tT1234567890123\n", 'T1234567890123'])]
    #[TestWith(['T123456789012', null])]
    #[TestWith(['T12345678901234', null])]
    #[TestWith(['T12345678901A3', null])]
    #[TestWith(['X1234567890123', null])]
    #[TestWith(['Ｔ１２３４５６７８９０１２３', 'T1234567890123'])]
    #[TestWith(['ｔ１２３４５６７８９０１２３', 'T1234567890123'])]
    #[TestWith(['１２３４５６７８９０１２３', 'T1234567890123'])]
    #[TestWith(['Ｔ　１２３４　５６７８　９０１２３', 'T1234567890123'])]
    public function normalize_registration_numberは入力を正規化する(?string $input, ?string $expected)
    {
        $this->assertSame($expected, Counterparty::normalizeRegistrationNumber($input));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCounterpartyForUser(User $user, array $attributes = []): Counterparty
    {
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引先認可テスト事業体']);

        return Counterparty::factory()->create($attributes + [
            'business_unit_id' => $unit->id,
        ]);
    }
}
