<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Data\CreditCardStatementLineSuggestion;
use App\Models\CreditCardStatementLine;
use App\Models\User;
use App\Services\CreditCardImport\MerchantNormalizers\MerchantNormalizerRegistry;
use LogicException;

/**
 * カード明細行から Counterparty の候補を提示するサービス。
 *
 * 明細の raw merchant_name をカード会社別 Normalizer で正規化し、
 * CounterpartyAliasResolver に問い合わせて既存 alias 一致を確認する。
 *
 * 学習(alias 記録)は行わない。ユーザーが候補を確定した時点で呼び出し側が
 * CounterpartyAliasResolver::record() を呼ぶ (責務分離)。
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
