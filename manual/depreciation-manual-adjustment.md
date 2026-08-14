# 減価償却明細を手動調整するには

未記帳の `DepreciationEntry` は、モデルの `adjust()` から手動調整できます。
調整した金額は翌年度以降の未償却残高計算にも反映され、`is_manually_adjusted = true` になった明細は再生成で上書きされません。

## 前提

- 対象の `DepreciationEntry` が未記帳であること
- actor に対象 `BusinessUnit` へアクセスできる `User` を渡せること
- `special_amount` が `0` であること

## code例

```php
use App\Models\DepreciationEntry;

$entry = DepreciationEntry::query()->findOrFail($entryId);

$entry = $entry->adjust([
    'total_amount' => 180001,
], $actor);
```

`deductible_amount` も明示したい場合は、同じ配列に渡します。

```php
$entry = $entry->adjust([
    'total_amount' => 180001,
    'deductible_amount' => 90000,
], $actor);
```

## 明細を年度と資産名で探す例

```php
$entry = DepreciationEntry::query()
    ->whereHas('fiscalYear', fn ($query) => $query->where('year', 2025))
    ->whereHas('fixedAsset', fn ($query) => $query->where('name', 'PRIUS'))
    ->firstOrFail();
```

## 補足

- `deductible_amount` を省略した場合は `business_usage_ratio` から再計算されます
- 記帳済み明細は調整できません
- 未償却残高がマイナスになる金額は指定できません
- 他事業体のユーザー、または `null` actor では認可エラーになります

## 調整後の確認

```php
$entry->refresh();

$entry->total_amount;
$entry->deductible_amount;
$entry->is_manually_adjusted;
$entry->ending_undepreciated_balance;
```
