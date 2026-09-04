<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Data\CreditCardLineCounterpartyOptions;
use App\Data\CreditCardStatementLineSuggestion;
use App\Data\NormalizedMerchant;
use App\Models\Counterparty;
use App\Models\CounterpartyAlias;
use App\Models\CreditCardStatementLine;
use App\Models\User;
use App\Services\CreditCardImport\MerchantNormalizers\MerchantNormalizerRegistry;
use LogicException;
use Throwable;

/**
 * カード明細行と Counterparty を対応付けるサービス。
 *
 * - suggest(): 明細の raw merchant_name を正規化して既存 alias 一致を返す (read)
 * - learn():  ユーザーが確定した (line, counterparty) の組を alias として学習する (write)
 *
 * どちらも正規化パイプラインは同一 (Normalizer → normalized_key)。
 * これにより「同じキーで問い合わせ、同じキーで記録する」対称性を担保する。
 */
class CounterpartyAliasSuggester
{
    use AuthorizesBusinessUnitAccess;

    public function __construct(
        private readonly MerchantNormalizerRegistry $normalizers,
        private readonly CounterpartyAliasResolver $resolver,
    ) {}

    /**
     * merchant_name が null/空の明細は「候補なし」で返す (Normalizer の空入力例外は握らない設計)。
     */
    public function suggest(CreditCardStatementLine $line, ?User $actor): CreditCardStatementLineSuggestion
    {
        $this->authorizeBusinessUnitAccess($line, $actor);

        $source = $this->resolveSource($line);
        $rawMerchant = (string) ($line->merchant_name ?? '');

        if (trim($rawMerchant) === '') {
            return new CreditCardStatementLineSuggestion(
                source: $source,
                normalizedKey: '',
                strippedTokens: [],
                suggestion: null,
            );
        }

        $normalizer = $this->normalizers->resolve($source);
        $normalized = $normalizer->normalize($rawMerchant);

        $suggestion = $this->resolver->resolve(
            $line->resolveBusinessUnit(),
            $source,
            $normalized->normalizedKey,
            $actor,
        );

        return new CreditCardStatementLineSuggestion(
            source: $source,
            normalizedKey: $normalized->normalizedKey,
            strippedTokens: $normalized->strippedTokens,
            suggestion: $suggestion,
        );
    }

    /**
     * 明細の raw merchant_name を正規化した結果だけを返す (alias テーブルには触らない)。
     *
     * suggest() が alias 一致検索まで含むのに対し、こちらは「候補文字列を作るための素材」
     * だけを返すので、DB 側の alias テーブルが未整備でも(migration 未実行など)動く。
     * UI で「学習候補は取れないが、normalize+split の候補ボタンだけは出したい」用途に使う。
     *
     * merchant_name が null/空なら normalizedKey='' の NormalizedMerchant を返す。
     */
    public function extractNormalized(CreditCardStatementLine $line, ?User $actor): NormalizedMerchant
    {
        $this->authorizeBusinessUnitAccess($line, $actor);

        $source = $this->resolveSource($line);
        $rawMerchant = (string) ($line->merchant_name ?? '');

        if (trim($rawMerchant) === '') {
            return new NormalizedMerchant(normalizedKey: '', strippedTokens: []);
        }

        return $this->normalizers->resolve($source)->normalize($rawMerchant);
    }

    /**
     * ユーザーが (line, counterparty) を確定した瞬間の学習エントリを alias に記録する。
     *
     * suggest() と同じ Normalizer/normalized_key で record() するので、次回同じ明細を
     * 正規化した際にちゃんと exact 一致で返せる。
     *
     * 学習を「行わない」ケースは以下:
     * - merchant_name が null/空: 空 key は Resolver.record() で拒否されるので、その前段で null を返す
     * - normalizer が空 key を吐いた: 同上
     *
     * 呼び出し側 (Registrar 等) は、Transaction 確定後に counterparty_id が付いていれば
     * この learn() を呼ぶだけでよい。戻り値の null は「学習対象外」を意味する (エラーではない)。
     */
    public function learn(
        CreditCardStatementLine $line,
        Counterparty $counterparty,
        User $actor,
    ): ?CounterpartyAlias {
        $this->authorizeBusinessUnitAccess($line, $actor);
        $this->authorizeBusinessUnitAccess($counterparty, $actor);

        $source = $this->resolveSource($line);
        $rawMerchant = (string) ($line->merchant_name ?? '');

        if (trim($rawMerchant) === '') {
            return null;
        }

        $normalizer = $this->normalizers->resolve($source);
        $normalized = $normalizer->normalize($rawMerchant);

        if ($normalized->normalizedKey === '') {
            return null;
        }

        return $this->resolver->record(
            $counterparty,
            $source,
            $normalized->normalizedKey,
            $rawMerchant,
            $actor,
        );
    }

    /**
     * 明細行に対する「取引先選択 UI の描画データ」を一括で組み立てる。
     *
     * - parse候補: normalized_key を空白・スラッシュ・括弧で split (単一トークンなら全体のみ)
     * - 関連 CP: normalized_key の各トークンが CP 名と部分一致 (case-insensitive)
     * - alias suggestion: alias テーブル参照。テーブル未整備でも fatal にせず null で返す
     *
     * suggestion が exact のときの CP は関連 CP に必ず含める
     * (name が一切マッチしなくても学習済みなら候補として見せたい)。
     *
     * @param  iterable<Counterparty>  $businessUnitCounterparties  この事業体の全 CP
     */
    public function listOptions(
        CreditCardStatementLine $line,
        ?User $actor,
        iterable $businessUnitCounterparties,
    ): CreditCardLineCounterpartyOptions {
        $this->authorizeBusinessUnitAccess($line, $actor);

        $source = $this->resolveSource($line);
        $rawMerchant = (string) ($line->merchant_name ?? '');

        $allCounterparties = $this->toIdentifierArray($businessUnitCounterparties);

        if (trim($rawMerchant) === '') {
            return new CreditCardLineCounterpartyOptions(
                source: $source,
                normalizedKey: '',
                parseCandidates: [],
                relevantCounterparties: [],
                allCounterparties: $allCounterparties,
                suggestion: null,
            );
        }

        $normalized = $this->normalizers->resolve($source)->normalize($rawMerchant);

        $suggestion = null;
        try {
            $suggestion = $this->resolver->resolve(
                $line->resolveBusinessUnit(),
                $source,
                $normalized->normalizedKey,
                $actor,
            );
        } catch (Throwable) {
            // alias テーブル未整備・一時的 DB エラー等。suggestion を諦めて他の候補は出す
        }

        $suggestionCpId = ($suggestion !== null && $suggestion->isExact())
            ? (int) $suggestion->counterparty->id
            : null;

        $relevant = $this->filterRelevantCounterparties(
            $normalized->normalizedKey,
            $allCounterparties,
            $suggestionCpId,
        );

        return new CreditCardLineCounterpartyOptions(
            source: $source,
            normalizedKey: $normalized->normalizedKey,
            parseCandidates: $this->splitCandidates($normalized->normalizedKey),
            relevantCounterparties: $relevant,
            allCounterparties: $allCounterparties,
            suggestion: $suggestion,
        );
    }

    /**
     * normalized_key を空白で分割 + 全体。単一トークンなら全体のみ。
     *
     * @return list<string>
     */
    private function splitCandidates(string $normalizedKey): array
    {
        $trimmed = trim($normalizedKey);

        if ($trimmed === '') {
            return [];
        }

        $tokens = array_values(array_filter(
            preg_split('/[\s\/／()（）]+/u', $trimmed) ?: [],
            fn (string $token): bool => $token !== '',
        ));

        $candidates = [];

        if (count($tokens) > 1) {
            foreach ($tokens as $token) {
                $candidates[] = $token;
            }
        }

        $candidates[] = $trimmed;

        return array_values(array_unique($candidates));
    }

    /**
     * normalized_key の各トークン (case-insensitive) が CP 名と部分一致するものを返す。
     * exact suggestion の CP は無条件に含める。
     *
     * @param  list<array{id: int, name: string}>  $allCounterparties
     * @return list<array{id: int, name: string}>
     */
    private function filterRelevantCounterparties(
        string $normalizedKey,
        array $allCounterparties,
        ?int $mustIncludeCounterpartyId,
    ): array {
        $tokens = array_values(array_filter(
            preg_split('/[\s\/／()（）]+/u', trim($normalizedKey)) ?: [],
            fn (string $token): bool => $token !== '',
        ));

        $tokens[] = trim($normalizedKey);

        $tokens = array_values(array_unique(array_map(
            fn (string $t): string => mb_strtolower($t),
            $tokens,
        )));

        $matched = [];
        $matchedIds = [];

        foreach ($allCounterparties as $cp) {
            $cpNameLower = mb_strtolower($cp['name']);

            $matches = false;

            if ($mustIncludeCounterpartyId !== null && $cp['id'] === $mustIncludeCounterpartyId) {
                $matches = true;
            }

            if (! $matches) {
                foreach ($tokens as $token) {
                    if ($token === '') {
                        continue;
                    }

                    if (mb_strpos($cpNameLower, $token) !== false
                        || mb_strpos($token, $cpNameLower) !== false) {
                        $matches = true;
                        break;
                    }
                }
            }

            if ($matches) {
                $matched[] = $cp;
                $matchedIds[] = $cp['id'];
            }
        }

        return $matched;
    }

    /**
     * @param  iterable<Counterparty>  $counterparties
     * @return list<array{id: int, name: string}>
     */
    private function toIdentifierArray(iterable $counterparties): array
    {
        $out = [];

        foreach ($counterparties as $cp) {
            $out[] = ['id' => (int) $cp->id, 'name' => (string) $cp->name];
        }

        return $out;
    }

    /**
     * 明細行の import 元 batch から parser_key を取り出す。
     *
     * 明細行と batch は独立した外部キーで結ばれているため、直接作成やデータ不整合によって
     * 「別 statement の batch を参照する明細」が理論的には作れてしまう。誤った Normalizer
     * を選ばないよう、batch は必ず「同じ statement 配下のもの」に絞り込んで取得する。
     * batch が見つからない (手入力/不整合) 場合はサジェスト対象外とみなして例外を投げる。
     */
    protected function resolveSource(CreditCardStatementLine $line): string
    {
        $batch = $line->importBatch()
            ->where('credit_card_statement_id', $line->credit_card_statement_id)
            ->first();

        if ($batch === null || ! is_string($batch->parser_key) || $batch->parser_key === '') {
            throw new LogicException('CreditCardStatementLine から parser_key を解決できません。');
        }

        return $batch->parser_key;
    }
}
