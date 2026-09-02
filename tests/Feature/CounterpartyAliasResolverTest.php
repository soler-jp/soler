<?php

namespace Tests\Feature;

use App\Data\CounterpartyAliasSuggestion;
use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\CounterpartyAlias;
use App\Models\User;
use App\Services\CounterpartyAliasResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CounterpartyAliasResolverTest extends TestCase
{
    use RefreshDatabase;

    // 全国区の代表的な merchant / 架空の ETC 区間のみ使用する。
    // ローカルな取引先や実在の地方地名はここに書かない。
    private const KEY_AMAZON = 'AMAZON.CO.JP';

    private const KEY_SEVEN_ELEVEN = 'セブンイレブン';

    private const KEY_MCDONALDS = 'マクドナルド';

    private const KEY_ETC_FICTIONAL = 'ETC サクラシ ツバキマチ';

    private CounterpartyAliasResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = app(CounterpartyAliasResolver::class);
    }

    #[Test]
    public function alias_が無いときは_null_を返す(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();

        $this->assertNull($this->resolver->resolve($unit, 'rakuten_csv_v1', self::KEY_AMAZON, $user));
    }

    #[Test]
    public function 同一_source_の一致は_exact_で返す(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'Amazon',
        ]);

        $this->resolver->record(
            $counterparty,
            'rakuten_csv_v1',
            self::KEY_AMAZON,
            'ＶＩＳＡ国内利用　VS AMAZON.CO.JP',
            $user,
        );

        $suggestion = $this->resolver->resolve($unit, 'rakuten_csv_v1', self::KEY_AMAZON, $user);

        $this->assertNotNull($suggestion);
        $this->assertTrue($counterparty->is($suggestion->counterparty));
        $this->assertSame(CounterpartyAliasSuggestion::CONFIDENCE_EXACT, $suggestion->confidence);
        $this->assertSame('rakuten_csv_v1', $suggestion->matchedSource);
        $this->assertTrue($suggestion->isExact());
    }

    #[Test]
    public function 別_source_での一致は_cross_source_で返す(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'セブンイレブン',
        ]);

        $this->resolver->record(
            $counterparty,
            'saison_csv_v1',
            self::KEY_SEVEN_ELEVEN,
            'セブン-イレブン',
            $user,
        );

        $suggestion = $this->resolver->resolve($unit, 'rakuten_csv_v1', self::KEY_SEVEN_ELEVEN, $user);

        $this->assertNotNull($suggestion);
        $this->assertTrue($counterparty->is($suggestion->counterparty));
        $this->assertSame(CounterpartyAliasSuggestion::CONFIDENCE_CROSS_SOURCE, $suggestion->confidence);
        $this->assertSame('saison_csv_v1', $suggestion->matchedSource);
        $this->assertFalse($suggestion->isExact());
    }

    #[Test]
    public function 同一_source_一致は_別_source_一致より優先される(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();

        $preferred = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'マクドナルド (楽天カード)',
        ]);
        $other = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'マクドナルド (セゾンカード)',
        ]);

        $this->resolver->record($other, 'saison_csv_v1', self::KEY_MCDONALDS, null, $user);
        $this->resolver->record($preferred, 'rakuten_csv_v1', self::KEY_MCDONALDS, null, $user);

        $suggestion = $this->resolver->resolve($unit, 'rakuten_csv_v1', self::KEY_MCDONALDS, $user);

        $this->assertNotNull($suggestion);
        $this->assertTrue($preferred->is($suggestion->counterparty));
        $this->assertSame(CounterpartyAliasSuggestion::CONFIDENCE_EXACT, $suggestion->confidence);
    }

    #[Test]
    public function record_は同一キーを別_counterparty_で上書きする(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();

        $first = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        $second = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        $created = $this->resolver->record($first, 'rakuten_csv_v1', self::KEY_ETC_FICTIONAL, 'ETCカード売上　ｻｸﾗｼ→ﾂﾊﾞｷﾏﾁ', $user);
        $updated = $this->resolver->record($second, 'rakuten_csv_v1', self::KEY_ETC_FICTIONAL, 'ETCカード売上　ｻｸﾗｼ→ﾂﾊﾞｷﾏﾁ', $user);

        $this->assertSame($created->id, $updated->id);
        $this->assertSame($second->id, $updated->counterparty_id);
        $this->assertSame(1, CounterpartyAlias::query()->count());
    }

    #[Test]
    public function 別_business_unit_の_alias_は漏れない(): void
    {
        [$userA, $unitA] = $this->makeUserAndUnit('事業体A');
        [$userB, $unitB] = $this->makeUserAndUnit('事業体B');

        $counterpartyB = Counterparty::factory()->create([
            'business_unit_id' => $unitB->id,
            'name' => 'Amazon (Bさんの)',
        ]);

        $this->resolver->record($counterpartyB, 'rakuten_csv_v1', self::KEY_AMAZON, null, $userB);

        $this->assertNull($this->resolver->resolve($unitA, 'rakuten_csv_v1', self::KEY_AMAZON, $userA));
    }

    #[Test]
    public function resolve_は_actor_が_null_なら拒否する(): void
    {
        [, $unit] = $this->makeUserAndUnit();

        $this->expectException(AuthorizationException::class);
        $this->resolver->resolve($unit, 'rakuten_csv_v1', self::KEY_AMAZON, null);
    }

    #[Test]
    public function resolve_は他_business_unit_の_actor_を拒否する(): void
    {
        [, $unitA] = $this->makeUserAndUnit('事業体A');
        [$userB] = $this->makeUserAndUnit('事業体B');

        $this->expectException(AuthorizationException::class);
        $this->resolver->resolve($unitA, 'rakuten_csv_v1', self::KEY_AMAZON, $userB);
    }

    #[Test]
    public function record_は他_business_unit_の_actor_を拒否する(): void
    {
        [, $unitA] = $this->makeUserAndUnit('事業体A');
        [$userB] = $this->makeUserAndUnit('事業体B');

        $counterpartyA = Counterparty::factory()->create(['business_unit_id' => $unitA->id]);

        $this->expectException(AuthorizationException::class);
        $this->resolver->record($counterpartyA, 'rakuten_csv_v1', self::KEY_AMAZON, null, $userB);
    }

    #[Test]
    public function 空の_normalized_key_は拒否する(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();

        $this->expectException(InvalidArgumentException::class);
        $this->resolver->resolve($unit, 'rakuten_csv_v1', '   ', $user);
    }

    #[Test]
    public function record_の_空の_normalized_key_も拒否する(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        $this->expectException(InvalidArgumentException::class);
        $this->resolver->record($counterparty, 'rakuten_csv_v1', '', null, $user);
    }

    #[Test]
    public function record_は_created_by_と_raw_pattern_を保存する(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        $alias = $this->resolver->record(
            $counterparty,
            'saison_csv_v1',
            self::KEY_SEVEN_ELEVEN,
            'ｾﾌﾞﾝｲﾚﾌﾞﾝ',
            $user,
        );

        $this->assertSame($user->id, $alias->created_by);
        $this->assertSame('ｾﾌﾞﾝｲﾚﾌﾞﾝ', $alias->raw_pattern);
    }

    #[Test]
    public function cross_source_で複数_counterparty_が候補になれば_null_を返す(): void
    {
        // 誤学習の防御：同じ normalized_key が別カード source で別 CP に学習されて
        // しまったとき、cross_source 一致を自動採用すると誤リンクを伝播させる。
        // ここでは Amazon の明細を、あるカードでは「Amazon」CP に、
        // 別のカードでは誤って新規作成した「Amazon Japan (誤登録)」CP に学習した状況を再現する。
        // UI 側で明示選択させるため resolve() は null を返す仕様。
        // (同じ merchant を意図的に別 CP に分けたい場合は normalized_key 側に
        //  識別子を含めるのがドメインの前提)
        [$user, $unit] = $this->makeUserAndUnit();

        $canonical = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'Amazon']);
        $accidental = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'Amazon Japan (誤登録)']);

        $this->resolver->record($canonical, 'saison_csv_v1', self::KEY_AMAZON, null, $user);
        $this->resolver->record($accidental, 'orico_csv_v1', self::KEY_AMAZON, null, $user);

        // まだ学習していない source (rakuten) から問い合わせると、
        // cross_source 候補が 2 つの別 CP になるため曖昧 → null。
        $this->assertNull(
            $this->resolver->resolve($unit, 'rakuten_csv_v1', self::KEY_AMAZON, $user)
        );
    }

    #[Test]
    public function cross_source_が複数_source_でも同一_counterparty_なら採用する(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();

        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'Amazon']);

        $this->resolver->record($counterparty, 'saison_csv_v1', self::KEY_AMAZON, null, $user);
        $this->resolver->record($counterparty, 'orico_csv_v1', self::KEY_AMAZON, null, $user);

        $suggestion = $this->resolver->resolve($unit, 'rakuten_csv_v1', self::KEY_AMAZON, $user);

        $this->assertNotNull($suggestion);
        $this->assertTrue($counterparty->is($suggestion->counterparty));
        $this->assertSame(CounterpartyAliasSuggestion::CONFIDENCE_CROSS_SOURCE, $suggestion->confidence);
    }

    #[Test]
    public function alias_モデルは_別_business_unit_の_counterparty_を許さない(): void
    {
        [, $unitA] = $this->makeUserAndUnit('事業体A');
        [, $unitB] = $this->makeUserAndUnit('事業体B');

        $counterpartyB = Counterparty::factory()->create(['business_unit_id' => $unitB->id]);

        $this->expectException(\LogicException::class);
        // resolver を通さず直接作成しても、モデルの saving フックで拒否される。
        CounterpartyAlias::query()->create([
            'business_unit_id' => $unitA->id,
            'counterparty_id' => $counterpartyB->id,
            'source' => 'rakuten_csv_v1',
            'normalized_key' => self::KEY_AMAZON,
            'raw_pattern' => null,
            'created_by' => null,
        ]);
    }

    #[Test]
    public function resolve_は_空_source_を拒否する(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();

        $this->expectException(InvalidArgumentException::class);
        $this->resolver->resolve($unit, '', self::KEY_AMAZON, $user);
    }

    #[Test]
    public function record_は_長すぎる_source_を拒否する(): void
    {
        [$user, $unit] = $this->makeUserAndUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        $this->expectException(InvalidArgumentException::class);
        $this->resolver->record($counterparty, str_repeat('x', 33), self::KEY_AMAZON, null, $user);
    }

    /**
     * @return array{0: User, 1: BusinessUnit}
     */
    private function makeUserAndUnit(string $name = '取引先エイリアステスト事業体'): array
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => $name]);

        return [$user, $unit];
    }
}
