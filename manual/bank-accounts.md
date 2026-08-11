# 銀行口座

この manual では、銀行口座を `BankAccount` モデルとして扱う現在の前提を説明します。

## 役割分担

銀行口座は、会計上の保存先と業務上の管理対象を分けて扱います。

- `BankAccount`
  - 銀行口座の業務モデル
  - 口座名、表示名、並び順、有効 / 無効の正本
- `SubAccount`
  - 仕訳の保存先
  - `BankAccount` に対応する会計上の受け皿

関係は次の通りです。

```text
BusinessUnit
  -> BankAccount
      -> SubAccount
          -> JournalEntry
```

## 現在の基本方針

- 銀行口座の登録・管理は `SubAccount` ではなく `BankAccount` を使う
- 仕訳は引き続き `SubAccount` に保存する
- UI 上の表示名は `BankAccount` を優先して使う
- `bank_accounts` が存在する事業では、銀行口座一覧や選択肢は `BankAccount` ベースで組み立てる

## 表示名

UI の表示名は次の優先順位です。

1. `bank_accounts.display_name`
2. `bank_accounts.name`

`SubAccount.name` は会計上の受け皿名として残りますが、通常の銀行口座表示の主役ではありません。

## 有効 / 無効

`bank_accounts.is_active` は表示フィルタだけでなく、新規入力の利用可否にも使います。

- `is_active = true`
  - 選択肢に出せる
- `is_active = false`
  - 既存仕訳は保持する
  - 新規入力の選択肢には出さない

## 登録方法

銀行口座の追加は `Account::addCustomSubAccount()` を直接使わず、`BankAccountCreator` を使います。

```php
use App\Services\BankAccountCreator;

$actor = auth()->user();
$businessUnit = $actor->selectedBusinessUnitOrFail();

$bankAccount = app(BankAccountCreator::class)->create(
    $businessUnit,
    'ひかり青空銀行',
    'メイン口座',
    null,
    $actor,
);
```

この処理で次が揃います。

- `BankAccount`
- 対応する `SubAccount`

## 期首残高

期首残高は `BankAccount` 自体には持たせません。

- 銀行口座本体は年度非依存
- 開始残高は期首仕訳で表現する

複数口座の期首残高をまとめて反映したい場合は `OpeningBalanceUpdater` を使います。

```php
use App\Services\OpeningBalanceUpdater;

$fiscalYear = $businessUnit->currentFiscalYear;

app(OpeningBalanceUpdater::class)->update($fiscalYear, [
    [
        'bank_account' => $bankAccount,
        'opening_balance' => 120000,
    ],
], $actor);
```

## 既存データとの互換

一部の読み取りでは、旧データ互換のために `その他の預金` 配下を読むフォールバックが残っています。

ただし運用上は、今後の銀行口座追加や UI の参照先として `SubAccount` 直運用を前提にしないでください。

## 関連

- [manual/accounts.md](accounts.md)
- [manual/opening-entries.md](opening-entries.md)
- [app/Models/BankAccount.php](../app/Models/BankAccount.php)
- [app/Services/BankAccountCreator.php](../app/Services/BankAccountCreator.php)
- [app/Services/OpeningBalanceUpdater.php](../app/Services/OpeningBalanceUpdater.php)
