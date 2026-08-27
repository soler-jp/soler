# 固定資産

## 固定資産一覧を取得するには

固定資産の一覧は `BusinessUnit` から取得できます。
ドメイン層では `allFixedAssets()` と `depreciatingFixedAssets(FiscalYear $fiscalYear)` が使えますが、一覧画面実装では `fixedAssets()` に必要な eager load を足して取得しています。

### code例

```php
$businessUnit = auth()->user()->selectedBusinessUnit;
$fiscalYear = $businessUnit->currentFiscalYear;

$allFixedAssets = $businessUnit->allFixedAssets();
$depreciatingFixedAssets = $businessUnit->depreciatingFixedAssets($fiscalYear);
```

`allFixedAssets()` は `depreciationEntries` をまとめて読み込む簡易 API です。
現在の固定資産一覧画面は、当年度の `depreciationEntries` や取得仕訳の revision 情報まで必要なため、専用クエリで取得しています。

### 補足

#### `BusinessUnit`

- `allFixedAssets()` は除却済み資産も含みます
- `depreciatingFixedAssets(FiscalYear $fiscalYear)` は、指定した年度に償却が発生する固定資産だけを返します

#### `FixedAsset`

- `acquisition_cost` で取得価額を参照できます
- `needsInitialOpeningTransfer(FiscalYear $fiscalYear)` で、その年度に期首残高計上が必要か判定できます

#### `DepreciationService`

- `isFullyDepreciated(FixedAsset $asset, FiscalYear $fiscalYear)` は、その年度に償却が発生しない場合に `true` を返します
- `calculateEndingUndepreciatedBalance(FixedAsset $asset, FiscalYear $fiscalYear)` でその年度末の未償却残高を取得できます

## 新車の登録をするには

普通車の新車は `DepreciationService::registerNewStandardCar()` で登録します。
このメソッドは、通常は登録対象年度の取得日のみ受け付けます。
登録対象年度より前に取得した資産を入れる場合は、`allowRegistration` を `true` にします。

### 前提

- 事業体が作成済みであること
- 登録対象年度の `FiscalYear` があること
- 通常登録では支払元の補助科目があること
- `fixedAssetData` に取得日と金額を渡すこと

ここでいう `FiscalYear` は、その固定資産をこのアプリに登録する年度です。
減価償却の記録はこの年度を上限に、取得日から順に作られます。
取得日が登録対象年度より前なら、通常登録では `InvalidArgumentException` になります。

### code例

```php
use App\Services\DepreciationService;
use App\Models\JournalEntry;

$fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
    $fiscalYear,
    $paymentSubAccount,
    [
        'name' => 'PRIUS',
        'acquisition_date' => '2025-10-03',
        'gross_amount' => 3_300_000,
        'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
    ],
    [
        'date' => '2025-10-03',
        'description' => 'PRIUSを購入',
    ],
);
```

### 過年度を登録する場合

登録対象年度より前に取得した普通車は、`registerNewStandardCar()` に `allowRegistration: true` を付けて強制登録します。

```php
use App\Models\JournalEntry;

$pastFixedAsset = app(DepreciationService::class)->registerNewStandardCar(
    $currentFiscalYear,
    $paymentSubAccount,
    [
        'name' => 'PRIUS',
        'acquisition_date' => '2025-10-03',
        'gross_amount' => 3_300_000,
        'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
    ],
    [
        'date' => '2025-10-03',
        'description' => 'PRIUSを購入',
    ],
    true,
);
```

この場合、登録時点では取得仕訳は作られません。
ただし、存在する `FiscalYear` に対しては、取得年度から登録対象年度まで減価償却明細が作成されます。
途中の年度が未作成なら、その年度はスキップされます。

開いている年度の帳簿に期首簿価を載せるには、別途 `registerInitialOpeningTransfer()` を呼びます。
一方、前年度を締めて翌年度へ繰り越すケースでは、`FiscalYearRollover` が固定資産専用の期首仕訳を自動生成します。

### 補足

- `asset_category` は `新車-普通車` になります
- `useful_life` は `72` になります
- 課税事業者でも免税事業者でも、呼び出し方は同じです
- 減価償却明細も同時に作成されます
- `FixedAsset` は `taxable_amount` と `tax_amount` を持ち、`acquisition_cost` はそこから算出されます
- 戻り値は作成された `FixedAsset` です

### 軽自動車の例

軽自動車の新車は `DepreciationService::registerNewLightCar()` で登録します。
耐用年数は 4年 です。

```php
$fixedAsset = app(DepreciationService::class)->registerNewLightCar(
    $fiscalYear,
    $paymentSubAccount,
    [
        'name' => 'N-BOX',
        'acquisition_date' => '2025-10-03',
        'gross_amount' => 2_200_000,
        'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
    ],
    [
        'date' => '2025-10-03',
        'description' => 'N-BOXを購入',
    ],
);
```

### 中古車の例

中古車は `registerUsedStandardCar()` / `registerUsedLightCar()` を使います。
`first_registration_date` が必須で、耐用年数は取得日との差分から自動計算されます。

```php
use App\Models\JournalEntry;

$fixedAsset = app(DepreciationService::class)->registerUsedLightCar(
    $fiscalYear,
    $paymentSubAccount,
    [
        'name' => '中古のN-BOX',
        'acquisition_date' => '2025-10-03',
        'first_registration_date' => '2021-04-01',
        'gross_amount' => 900_000,
        'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
    ],
    [
        'date' => '2025-10-03',
        'description' => '中古のN-BOXを購入',
    ],
);
```

### 税込40万円以上の新品パソコンの例

新品パソコンを固定資産として登録する場合は、`DepreciationService::registerFixedAsset()` を使います。
この例では、税込取得価額が 44万円、耐用年数が 4年 です。

```php
use App\Models\JournalEntry;

$fixedAsset = app(DepreciationService::class)->registerFixedAsset(
    $fiscalYear,
    $assetSubAccount,
    $paymentSubAccount,
    [
        'name' => '業務用ノートPC',
        'asset_category' => 'machinery',
        'acquisition_date' => '2025-10-03',
        'gross_amount' => 440_000,
        'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        'depreciation_method' => 'straight_line',
        'useful_life' => 48,
    ],
    [
        'date' => '2025-10-03',
        'description' => '業務用ノートPCを購入',
    ],
);
```

### 償却予定スケジュールを取得するには

登録済みの `FixedAsset` から、これからの年度別の償却予定を取得できます。
`DepreciationService::calculateDepreciationScheduleUntilFullyDepreciated()` に `FixedAsset` を渡すと、年度をキーにした配列が返ります。

```php
use App\Models\JournalEntry;

$assetSubAccount = $businessUnit->subAccounts()
    ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
    ->firstOrFail();

$paymentSubAccount = $businessUnit->subAccounts()
    ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
    ->firstOrFail();

$fixedAsset = app(DepreciationService::class)->registerFixedAsset(
    $fiscalYear,
    $assetSubAccount,
    $paymentSubAccount,
    [
        'name' => 'サーバー機器',
        'asset_category' => 'machinery',
        'acquisition_date' => '2023-10-01',
        'gross_amount' => 480_000,
        'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        'depreciation_method' => 'straight_line',
        'useful_life' => 48,
    ],
    [
        'date' => '2023-10-01',
        'description' => 'サーバー機器を購入',
    ],
    true,
);

$schedule = app(DepreciationService::class)
    ->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset);
```

この例の返り値は次のとおりです。

```php
[
    2023 => [
        'months' => 3,
        'opening_balance' => 480_000,
        'ordinary_amount' => 30_000,
        'special_amount' => 0,
        'total_amount' => 30_000,
        'ending_balance' => 450_000,
    ],
    2024 => [
        'months' => 12,
        'opening_balance' => 450_000,
        'ordinary_amount' => 120_000,
        'special_amount' => 0,
        'total_amount' => 120_000,
        'ending_balance' => 330_000,
    ],
    2025 => [
        'months' => 12,
        'opening_balance' => 330_000,
        'ordinary_amount' => 120_000,
        'special_amount' => 0,
        'total_amount' => 120_000,
        'ending_balance' => 210_000,
    ],
    2026 => [
        'months' => 12,
        'opening_balance' => 210_000,
        'ordinary_amount' => 120_000,
        'special_amount' => 0,
        'total_amount' => 120_000,
        'ending_balance' => 90_000,
    ],
    2027 => [
        'months' => 9,
        'opening_balance' => 90_000,
        'ordinary_amount' => 90_000,
        'special_amount' => 0,
        'total_amount' => 90_000,
        'ending_balance' => 0,
    ],
]
```

この結果は [`tests/Feature/DepreciationServiceTest.php`](../tests/Feature/DepreciationServiceTest.php) の `減価償却予定は年度ごとの配列として取得できる` で同じ配列を検証しています。

## 減価償却明細を扱うには

`DepreciationEntry` は `FiscalYear` と `FixedAsset` に紐づく減価償却明細です。
`registerFixedAsset()` や `registerNewStandardCar()` などの登録処理の中で、取得年度から登録対象年度までの分がまとめて作成されます。

### 作成方法

`DepreciationEntry` は、固定資産の登録時に自動生成されます。
存在する `FiscalYear` の分だけ保存され、未作成の年度はスキップされます。
後から `FiscalYear` を作成した場合は、その年度分が自動で補完されます。

```php
DepreciationEntry::updateOrCreate(
    [
        'fiscal_year_id' => $fiscalYear->id,
        'fixed_asset_id' => $asset->id,
    ],
    [
        'months' => 12,
        'ordinary_amount' => 120_000,
        'special_amount' => 0,
        'total_amount' => 120_000,
        'business_usage_ratio' => 1.00,
        'deductible_amount' => 120_000,
        'transaction_id' => null,
    ],
);
```

`business_usage_ratio` は固定資産の事業使用割合です。
`deductible_amount` は `total_amount × business_usage_ratio` の切り捨てで計算されます。
`FiscalYear` が未作成の年度はスキップされます。

### 過年度取得資産の期首残高を計上するには

開いている年度に過年度取得資産を登録しただけでは、当年度の帳簿に資産残高はまだ入りません。
その年度の期首残高として載せるには `registerInitialOpeningTransfer()` を使います。

```php
app(DepreciationService::class)->registerInitialOpeningTransfer(
    $fixedAsset,
    $fiscalYear,
    $user,
);
```

この処理は `opening_entry_type = fixed_asset` の専用期首仕訳を使います。
一般の期首仕訳（現金・預金・棚卸など）とは分離され、複数資産がある場合は同じ fixed asset 期首仕訳に借方行が追加されます。

### 減価償却明細を修正するには

`DepreciationEntry` を直接 `update()` するのではなく、`DepreciationService::adjustEntry()` を使います。
この API は `opening_balance_override`、事業使用割合、記帳済み仕訳との同期まで面倒を見ます。

```php
$entry = $fiscalYear->depreciationEntries()
    ->where('fixed_asset_id', $fixedAsset->id)
    ->firstOrFail();

app(DepreciationService::class)->adjustEntry(
    $entry,
    [
        'opening_balance' => 500_000,
        'ordinary_amount' => 120_000,
        'special_amount' => 0,
        'business_usage_ratio' => 0.8,
    ],
    $user,
);
```

- `opening_balance` を変えると、必要に応じて固定資産専用の期首仕訳も改訂されます
- `total_amount` は `ordinary_amount + special_amount` で再計算されます
- `deductible_amount` は `total_amount × business_usage_ratio` の切り捨てで再計算されます
- 当年度取得資産には `opening_balance` override を設定できません

### 固定資産自体を修正するには

固定資産の取得価額や取得日を直すときは `updateFixedAsset()` または車種別の `updateNewStandardCar()` などを使います。
ただし、期首振替・減価償却仕訳・手動調整がすでにある資産は編集できません。

### Transaction に変換して保存するには

未記帳の `DepreciationEntry` は、`DepreciationService::registerTransactionFor()` で仕訳に変換できます。
変換後は `transaction_id` が入るので、`DepreciationEntry::isUnposted()` は `false` になります。

```php
$entry = $fiscalYear->depreciationEntries()
    ->where('fixed_asset_id', $fixedAsset->id)
    ->firstOrFail();

app(DepreciationService::class)->registerTransactionFor($entry, $user);
```

この処理では、年度末日付の調整仕訳が作られます。
借方は `減価償却費`、貸方は対象固定資産の補助科目で、どちらも `deductible_amount` を使います。
すでに記帳済みの明細に対して呼ぶと例外になります。

UI から事業使用割合を指定しながら計上する場合は、`postWithRatio(DepreciationEntry $entry, float $businessUsageRatio, User $actor)` を使います。
