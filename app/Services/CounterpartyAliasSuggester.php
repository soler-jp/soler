<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Data\CreditCardStatementLineSuggestion;
use App\Models\Counterparty;
use App\Models\CounterpartyAlias;
use App\Models\CreditCardStatementLine;
use App\Models\User;
use App\Services\CreditCardImport\MerchantNormalizers\MerchantNormalizerRegistry;
use LogicException;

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
