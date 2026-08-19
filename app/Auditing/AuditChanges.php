<?php

namespace App\Auditing;

use App\Models\DepreciationEntry;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Transaction;

/**
 * `changes` 列に書き込む JSON の shape を型付きで表現する値オブジェクト。
 *
 * トップレベル構造は `{"subject": {...}, "related": {...}}` に固定。
 * インスタンス化は事故防止のためイベント専用ファクトリ経由のみ推奨。
 * 引数なしコンストラクタは「changes なしイベント」のデフォルト値専用。
 */
final class AuditChanges
{
    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $subject
     * @param  array<string, array{created?: array<int, array<string, mixed>>, updated?: array<int, array<string, mixed>>, deleted?: array<int, array<string, mixed>>}>  $related
     */
    public function __construct(
        public readonly array $subject = [],
        public readonly array $related = [],
        public readonly int $payloadVersion = 1,
    ) {}

    /**
     * @return array{subject: mixed, related: mixed}
     */
    public function toArray(): array
    {
        return [
            'subject' => $this->subject === [] ? new \stdClass : $this->subject,
            'related' => $this->related === [] ? new \stdClass : $this->related,
        ];
    }

    public function isEmpty(): bool
    {
        return $this->subject === [] && $this->related === [];
    }

    /**
     * transaction.created 用の shape を構築する。
     *
     * 作成イベントなので、subject の各フィールドは [null, 新値] のペア、
     * related.journal_entries.created に仕訳を並べる。
     */
    public static function forTransactionCreated(Transaction $transaction): self
    {
        $transaction->loadMissing('journalEntries');

        return new self(
            subject: [
                'date' => [null, self::formatDate($transaction->date)],
                'description' => [null, $transaction->description],
                'remarks' => [null, $transaction->remarks],
                'counterparty_id' => [null, $transaction->counterparty_id],
                'is_planned' => [null, (bool) $transaction->is_planned],
                'is_opening_entry' => [null, (bool) $transaction->is_opening_entry],
                'is_adjusting_entry' => [null, (bool) $transaction->is_adjusting_entry],
            ],
            related: [
                'journal_entries' => [
                    'created' => $transaction->journalEntries
                        ->map(fn (JournalEntry $entry): array => [
                            'id' => $entry->getKey(),
                            'attributes' => array_filter([
                                'sub_account_id' => $entry->sub_account_id,
                                'type' => $entry->type,
                                'net_amount' => $entry->net_amount,
                                'tax_amount' => $entry->tax_amount,
                                'tax_type' => $entry->tax_type,
                                'business_ratio' => $entry->business_ratio,
                            ], fn (mixed $value): bool => $value !== null),
                        ])
                        ->values()
                        ->all(),
                ],
            ],
        );
    }

    /**
     * transaction.deactivated 用の shape を構築する。
     *
     * サンプルファクトリ。同一パターンで他イベントも追加する。
     */
    public static function forTransactionDeactivated(Transaction $transaction): self
    {
        return new self(
            subject: [
                'is_active' => [true, false],
                'deactivated_at' => [null, self::formatTimestamp($transaction->deactivated_at)],
            ],
        );
    }

    public static function forTransactionRevised(Transaction $transaction): self
    {
        $transaction->loadMissing('journalEntries');

        return new self(
            subject: [
                'revision_reason' => [null, $transaction->revision_reason],
            ],
            related: [
                'journal_entries' => [
                    'created' => $transaction->journalEntries
                        ->map(fn (JournalEntry $entry): array => [
                            'id' => $entry->getKey(),
                            'attributes' => array_filter([
                                'sub_account_id' => $entry->sub_account_id,
                                'type' => $entry->type,
                                'net_amount' => $entry->net_amount,
                                'tax_amount' => $entry->tax_amount,
                                'tax_type' => $entry->tax_type,
                                'business_ratio' => $entry->business_ratio,
                            ], fn (mixed $value): bool => $value !== null),
                        ])
                        ->values()
                        ->all(),
                ],
            ],
        );
    }

    /**
     * fixed_asset.created 用の shape を構築する。
     *
     * 作成イベントなので、subject の各フィールドは [null, 新値] のペアで表す。
     */
    public static function forFixedAssetCreated(FixedAsset $asset): self
    {
        return new self(
            subject: [
                'name' => [null, $asset->name],
                'asset_category' => [null, $asset->asset_category],
                'acquisition_date' => [null, self::formatDate($asset->acquisition_date)],
                'first_registration_date' => [null, self::formatDate($asset->first_registration_date)],
                'taxable_amount' => [null, $asset->taxable_amount],
                'tax_amount' => [null, $asset->tax_amount],
                'useful_life' => [null, $asset->useful_life],
                'depreciation_method' => [null, $asset->depreciation_method],
            ],
        );
    }

    /**
     * fixed_asset.updated 用の shape を構築する。
     * 変更されたフィールドのみ [旧値, 新値] のペアで載せる。何も変わっていなければ
     * subject は空になり、AuditChanges::isEmpty() が true を返す。
     */
    public static function forFixedAssetUpdated(FixedAsset $before, FixedAsset $after): self
    {
        $extractors = [
            'name' => fn (FixedAsset $a): mixed => $a->name,
            'asset_category' => fn (FixedAsset $a): mixed => $a->asset_category,
            'acquisition_date' => fn (FixedAsset $a): mixed => self::formatDate($a->acquisition_date),
            'first_registration_date' => fn (FixedAsset $a): mixed => self::formatDate($a->first_registration_date),
            'taxable_amount' => fn (FixedAsset $a): mixed => $a->taxable_amount,
            'tax_amount' => fn (FixedAsset $a): mixed => $a->tax_amount,
            'useful_life' => fn (FixedAsset $a): mixed => $a->useful_life,
            'depreciation_method' => fn (FixedAsset $a): mixed => $a->depreciation_method,
        ];

        $subject = [];
        foreach ($extractors as $field => $extractor) {
            $old = $extractor($before);
            $new = $extractor($after);
            if ($old !== $new) {
                $subject[$field] = [$old, $new];
            }
        }

        return new self(subject: $subject);
    }

    public static function forDepreciationEntryUpdated(DepreciationEntry $before, DepreciationEntry $after): self
    {
        $extractors = [
            'ordinary_amount' => fn (DepreciationEntry $entry): mixed => (int) $entry->ordinary_amount,
            'special_amount' => fn (DepreciationEntry $entry): mixed => (int) $entry->special_amount,
            'total_amount' => fn (DepreciationEntry $entry): mixed => (int) $entry->total_amount,
            'business_usage_ratio' => fn (DepreciationEntry $entry): mixed => self::formatDecimal($entry->business_usage_ratio, 2),
            'deductible_amount' => fn (DepreciationEntry $entry): mixed => (int) $entry->deductible_amount,
            'is_manually_adjusted' => fn (DepreciationEntry $entry): mixed => (bool) $entry->is_manually_adjusted,
            'opening_balance_override' => fn (DepreciationEntry $entry): mixed => $entry->opening_balance_override !== null
                ? (int) $entry->opening_balance_override
                : null,
            'transaction_id' => fn (DepreciationEntry $entry): mixed => $entry->transaction_id !== null
                ? (int) $entry->transaction_id
                : null,
        ];

        $subject = [];
        foreach ($extractors as $field => $extractor) {
            $old = $extractor($before);
            $new = $extractor($after);
            if ($old !== $new) {
                $subject[$field] = [$old, $new];
            }
        }

        return new self(subject: $subject);
    }

    private static function formatDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string) $value;
    }

    private static function formatTimestamp(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('c');
        }

        return (string) $value;
    }

    private static function formatDecimal(mixed $value, int $scale): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float) $value, $scale, '.', '');
    }
}
