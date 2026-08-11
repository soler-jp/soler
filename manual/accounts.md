# 勘定科目と補助科目を追加する

この manual では、事業体ごとのカスタム `Account` / `SubAccount` を追加する方法を説明します。

入口は次の 2 つです。

- `BusinessUnit::addCustomAccount()`
- `Account::addCustomSubAccount()`

## 前提

- 対象の `User` があること
- 対象の `BusinessUnit` がその `User` に属していること
- 操作は `vendor/bin/sail artisan tinker` など、アプリケーションコンテキスト内で行うこと

## 勘定科目を追加する

`BusinessUnit::addCustomAccount()` は、勘定科目を追加し、あわせて初期の補助科目を 1 件作成します。

### 同名の補助科目を自動作成する

第3引数に `null` を渡すと、`Account` と同じ名前の `SubAccount` が作成されます。

```php
$user = App\Models\User::findOrFail(1);
$businessUnit = $user->businessUnits()->findOrFail(10);

$account = $businessUnit->addCustomAccount(
    App\Models\Account::TYPE_EXPENSE,
    '会議費',
    null,
    $user,
);
```

この場合は次の 2 件が作成されます。

- `Account: 会議費`
- `SubAccount: 会議費`

### 別名の補助科目を同時に作成する

第3引数に補助科目名を指定すると、初期補助科目名を上書きできます。

```php
$user = App\Models\User::findOrFail(1);
$businessUnit = $user->businessUnits()->findOrFail(10);

$account = $businessUnit->addCustomAccount(
    App\Models\Account::TYPE_EXPENSE,
    '会議費',
    '役員会議',
    $user,
);
```

この場合は次の 2 件が作成されます。

- `Account: 会議費`
- `SubAccount: 役員会議`

## 既存の勘定科目に補助科目を追加する

既存 `Account` に補助科目だけを追加したい場合は、`Account::addCustomSubAccount()` を使います。

```php
$user = App\Models\User::findOrFail(1);
$businessUnit = $user->businessUnits()->findOrFail(10);
$account = $businessUnit->getAccountByName('会議費');

$subAccount = $account->addCustomSubAccount('定例会議', $user);
```

## 銀行口座を登録する

現在は、銀行口座を `SubAccount` の名前運用ではなく `BankAccount` モデルとして扱います。

銀行口座を追加したい場合は、`Account::addCustomSubAccount()` を直接使わず `BankAccountCreator` を使います。

### `addCustomSubAccount()` との違い

- `addCustomSubAccount()` は補助科目を 1 件追加するだけ
- `BankAccountCreator` は銀行口座登録という業務操作をまとめて扱う
- 対応する `SubAccount` を `その他の預金` 配下に作成または再利用する
- 表示名や有効 / 無効など、銀行口座専用メタ情報の保存先は `BankAccount`

### code例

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

### 期首残高もあわせて反映する例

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

`opening_balance = 0` の場合でも登録できます。この場合は銀行口座自体は作成されますが、期首仕訳への借方行は追加しません。

## 注意点

- `BusinessUnit` は必ず `$user->businessUnits()->findOrFail(...)` などで取得し、他ユーザーの事業体を直接触らないこと
- 同一事業体で同名の `Account` を `addCustomAccount()` しようとすると例外になります
- 同一 `Account` で同名の `SubAccount` を追加すると DB の一意制約で失敗します
- `addCustomSubAccount('')` のような空文字は許可しません
- `BankAccountCreator` は actor が対象 `BusinessUnit` にアクセスできない場合、`AuthorizationException` を投げます
- `BankAccountCreator` では、銀行名が空文字または空白のみの場合は `DomainException` になります
- `OpeningBalanceUpdater` の `opening_balance` は 0 円以上でなければなりません
- 銀行口座の業務上の正本は `BankAccount` であり、`SubAccount` は仕訳保存先です

## 参考

- [app/Models/BusinessUnit.php](../app/Models/BusinessUnit.php)
- [app/Models/Account.php](../app/Models/Account.php)
- [manual/bank-accounts.md](bank-accounts.md)
- [app/Models/BankAccount.php](../app/Models/BankAccount.php)
- [app/Services/BankAccountCreator.php](../app/Services/BankAccountCreator.php)
- [app/Services/OpeningBalanceUpdater.php](../app/Services/OpeningBalanceUpdater.php)
- [tests/Unit/BusinessUnitTest.php](../tests/Unit/BusinessUnitTest.php)
- [tests/Feature/SubAccountTest.php](../tests/Feature/SubAccountTest.php)
- [tests/Feature/Setup/BankAccountCreatorTest.php](../tests/Feature/Setup/BankAccountCreatorTest.php)
- [tests/Feature/Setup/OpeningBalanceUpdaterTest.php](../tests/Feature/Setup/OpeningBalanceUpdaterTest.php)
