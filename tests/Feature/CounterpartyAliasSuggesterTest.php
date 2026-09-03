<?php

namespace Tests\Feature;

use App\Data\CounterpartyAliasSuggestion;
use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\CounterpartyAlias;
use App\Models\CreditCard;
use App\Models\CreditCardImportBatch;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use App\Models\User;
use App\Services\CounterpartyAliasResolver;
use App\Services\CounterpartyAliasSuggester;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CounterpartyAliasSuggesterTest extends TestCase
{
    use RefreshDatabase;

    // テストで使う店名は全国区のブランドのみ。ETC の区間名は架空。
    private CounterpartyAliasSuggester $suggester;

    private CounterpartyAliasResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->suggester = app(CounterpartyAliasSuggester::class);
        $this->resolver = app(CounterpartyAliasResolver::class);
    }

    #[Test]
    public function 未学習の明細は_source_と_normalized_key_だけ返す(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $line = $this->makeLine($unit, 'rakuten_csv_v1', 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP');

        $result = $this->suggester->suggest($line, $user);

        $this->assertSame('rakuten_csv_v1', $result->source);
        $this->assertSame('AMAZON.CO.JP', $result->normalizedKey);
        $this->assertNull($result->suggestion);
        $this->assertFalse($result->hasSuggestion());
    }

    #[Test]
    public function 既に学習済みなら_exact_で候補を返す(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'Amazon']);
        $this->resolver->record($counterparty, 'rakuten_csv_v1', 'AMAZON.CO.JP', 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP', $user);

        $line = $this->makeLine($unit, 'rakuten_csv_v1', 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP');

        $result = $this->suggester->suggest($line, $user);

        $this->assertTrue($result->hasSuggestion());
        $this->assertTrue($counterparty->is($result->suggestion->counterparty));
        $this->assertSame(CounterpartyAliasSuggestion::CONFIDENCE_EXACT, $result->suggestion->confidence);
    }

    #[Test]
    public function 別_source_で学習済みなら_cross_source_で候補を返す(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'セブンイレブン']);
        $this->resolver->record($counterparty, 'orico_csv_v1', 'セブン-イレブン', 'ｾﾌﾞﾝ-ｲﾚﾌﾞﾝ', $user);

        $line = $this->makeLine($unit, 'rakuten_csv_v1', 'ＪＣＢ国内利用　QP  ｾﾌﾞﾝ-ｲﾚﾌﾞﾝ');

        $result = $this->suggester->suggest($line, $user);

        $this->assertTrue($result->hasSuggestion());
        $this->assertSame(CounterpartyAliasSuggestion::CONFIDENCE_CROSS_SOURCE, $result->suggestion->confidence);
    }

    #[Test]
    public function etc_明細は路線を含めず_etc_キーで解決される(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'NEXCO']);
        $this->resolver->record($counterparty, 'rakuten_csv_v1', 'ETC', 'ＥＴＣカード売上　ｻｸﾗｼ　ﾂﾊﾞｷﾏﾁ', $user);

        // 別の架空区間の ETC 明細でも同じ CP に紐づくべき
        $line = $this->makeLine($unit, 'rakuten_csv_v1', 'ＥＴＣカード売上　ﾂﾊﾞｷﾏﾁ　ｻｸﾗｼ');

        $result = $this->suggester->suggest($line, $user);

        $this->assertSame('ETC', $result->normalizedKey);
        $this->assertTrue($result->hasSuggestion());
        $this->assertTrue($counterparty->is($result->suggestion->counterparty));
    }

    #[Test]
    public function 未登録_source_は_generic_で正規化してヒットしない(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $line = $this->makeLine($unit, 'saison_csv_v1', 'ｽﾀｰﾊﾞｯｸｽ ｺｰﾋｰ');

        $result = $this->suggester->suggest($line, $user);

        $this->assertSame('saison_csv_v1', $result->source);
        $this->assertSame('スターバックス コーヒー', $result->normalizedKey);
        $this->assertFalse($result->hasSuggestion());
    }

    #[Test]
    public function actor_が_null_なら拒否する(): void
    {
        [, $unit] = $this->makeUserAndUnit();
        $line = $this->makeLine($unit, 'rakuten_csv_v1', 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP');

        $this->expectException(AuthorizationException::class);
        $this->suggester->suggest($line, null);
    }

    #[Test]
    public function 他_business_unit_の_actor_を拒否する(): void
    {
        [, $unitA] = $this->makeUserAndUnit('事業体A');
        [$userB] = $this->makeUserAndUnit('事業体B');
        $line = $this->makeLine($unitA, 'rakuten_csv_v1', 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP');

        $this->expectException(AuthorizationException::class);
        $this->suggester->suggest($line, $userB);
    }

    #[Test]
    public function import_batch_が付いていない明細は_例外(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $card = CreditCard::factory()->create(['business_unit_id' => $unit->id]);
        $statement = CreditCardStatement::factory()->create(['credit_card_id' => $card->id]);
        // import batch を紐付けない
        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => null,
            'merchant_name' => 'AMAZON.CO.JP',
        ]);

        $this->expectException(LogicException::class);
        $this->suggester->suggest($line, $user);
    }

    #[Test]
    public function batch_が別_statement_由来だと_解決できず例外(): void
    {
        // 明細行と、別 statement 配下の import batch を強引に紐付けた不整合ケース。
        // resolveSource() は line.credit_card_statement_id と batch.credit_card_statement_id の
        // 一致を要求するため、別 statement の parser_key を拾わず例外になる。
        [$user, $unit] = $this->makeUserAndUnit();
        $card = CreditCard::factory()->create(['business_unit_id' => $unit->id]);
        $statementA = CreditCardStatement::factory()->create(['credit_card_id' => $card->id]);
        $statementB = CreditCardStatement::factory()->create([
            'credit_card_id' => $card->id,
            'statement_year' => $statementA->statement_year - 1, // (card,year,month) の unique を回避
        ]);
        $batchB = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statementB->id,
            'parser_key' => 'rakuten_csv_v1',
        ]);
        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statementA->id,
            'credit_card_import_batch_id' => $batchB->id, // 別 statement の batch を参照
            'merchant_name' => 'AMAZON.CO.JP',
        ]);

        $this->expectException(LogicException::class);
        $this->suggester->suggest($line, $user);
    }

    #[Test]
    public function merchant_name_が_null_なら候補なしを返す(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $card = CreditCard::factory()->create(['business_unit_id' => $unit->id]);
        $statement = CreditCardStatement::factory()->create(['credit_card_id' => $card->id]);
        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'parser_key' => 'rakuten_csv_v1',
        ]);
        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'merchant_name' => null,
        ]);

        $result = $this->suggester->suggest($line, $user);

        $this->assertSame('rakuten_csv_v1', $result->source);
        $this->assertSame('', $result->normalizedKey);
        $this->assertFalse($result->hasSuggestion());
    }

    #[Test]
    public function merchant_name_が_空文字なら候補なしを返す(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $card = CreditCard::factory()->create(['business_unit_id' => $unit->id]);
        $statement = CreditCardStatement::factory()->create(['credit_card_id' => $card->id]);
        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'parser_key' => 'rakuten_csv_v1',
        ]);
        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'merchant_name' => '   ',
        ]);

        $result = $this->suggester->suggest($line, $user);

        $this->assertSame('', $result->normalizedKey);
        $this->assertFalse($result->hasSuggestion());
    }

    #[Test]
    public function learn_は_alias_を新規記録する(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'Amazon']);
        $line = $this->makeLine($unit, 'rakuten_csv_v1', 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP');

        $alias = $this->suggester->learn($line, $counterparty, $user);

        $this->assertNotNull($alias);
        $this->assertSame($counterparty->id, $alias->counterparty_id);
        $this->assertSame('rakuten_csv_v1', $alias->source);
        $this->assertSame('AMAZON.CO.JP', $alias->normalized_key);
        $this->assertSame('ＶＩＳＡ国内利用　VS AMAZON.CO.JP', $alias->raw_pattern);

        // 学習後は suggest() が exact でヒットする
        $suggestion = $this->suggester->suggest($line, $user);
        $this->assertTrue($suggestion->hasSuggestion());
        $this->assertSame(CounterpartyAliasSuggestion::CONFIDENCE_EXACT, $suggestion->suggestion->confidence);
    }

    #[Test]
    public function learn_は_同じキーの学習を上書きする(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $first = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        $second = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        $line = $this->makeLine($unit, 'rakuten_csv_v1', 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP');

        $this->suggester->learn($line, $first, $user);
        $updated = $this->suggester->learn($line, $second, $user);

        $this->assertSame($second->id, $updated->counterparty_id);
        $this->assertSame(1, CounterpartyAlias::query()->count());
    }

    #[Test]
    public function learn_は_etc_明細を路線非依存で集約学習する(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'NEXCO']);
        $lineA = $this->makeLine($unit, 'rakuten_csv_v1', 'ＥＴＣカード売上　ｻｸﾗｼ　ﾂﾊﾞｷﾏﾁ');

        $this->suggester->learn($lineA, $counterparty, $user);

        // 別区間の ETC 明細でも同じ alias にヒット
        $lineB = $this->makeLine($unit, 'rakuten_csv_v1', 'ＥＴＣカード売上　ﾂﾊﾞｷﾏﾁ　ｻｸﾗｼ');
        $suggestion = $this->suggester->suggest($lineB, $user);

        $this->assertTrue($suggestion->hasSuggestion());
        $this->assertTrue($counterparty->is($suggestion->suggestion->counterparty));
    }

    #[Test]
    public function learn_は_merchant_null_なら_null_を返す(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        $card = CreditCard::factory()->create(['business_unit_id' => $unit->id]);
        $statement = CreditCardStatement::factory()->create(['credit_card_id' => $card->id]);
        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'parser_key' => 'rakuten_csv_v1',
        ]);
        $line = CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'merchant_name' => null,
        ]);

        $result = $this->suggester->learn($line, $counterparty, $user);

        $this->assertNull($result);
        $this->assertSame(0, CounterpartyAlias::query()->count());
    }

    #[Test]
    public function learn_は_他_business_unit_の_counterparty_を拒否する(): void
    {
        [$userA, $unitA] = $this->makeUserAndUnit('事業体A');
        [, $unitB] = $this->makeUserAndUnit('事業体B');
        $counterpartyB = Counterparty::factory()->create(['business_unit_id' => $unitB->id]);
        $line = $this->makeLine($unitA, 'rakuten_csv_v1', 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP');

        $this->expectException(AuthorizationException::class);
        $this->suggester->learn($line, $counterpartyB, $userA);
    }

    /**
     * @return array{0: User, 1: BusinessUnit}
     */
    private function makeUserAndUnit(string $name = 'サジェスターテスト事業体'): array
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => $name]);

        return [$user, $unit];
    }

    private function makeLine(BusinessUnit $unit, string $parserKey, string $merchantName): CreditCardStatementLine
    {
        $card = CreditCard::factory()->create(['business_unit_id' => $unit->id]);
        $statement = CreditCardStatement::factory()->create(['credit_card_id' => $card->id]);
        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'parser_key' => $parserKey,
        ]);

        return CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $batch->id,
            'merchant_name' => $merchantName,
        ]);
    }
}
