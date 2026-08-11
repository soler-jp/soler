# Bank Account Model Design

このドキュメントは、銀行口座を `SubAccount` の名前運用から切り出し、まずは単一 `BusinessUnit` 前提でモデル化するための設計メモである。

本ドキュメントは、次の前提を置く。

- 初回実装では `1 BusinessUnit` 前提で進める
- 既存の会計ロジックは当面 `SubAccount` を正本として維持する
- 年度依存情報は口座本体に載せない
- 2026年8月11日時点では公開済みだが実利用は始まっていない前提とし、必要なら backfill を行ってもよい

## 目的

- 銀行口座を `SubAccount.name` だけで表現する状態をやめる
- 銀行口座専用の業務メタ情報を持てるようにする
- 既存の仕訳・集計・年度計算を一気に壊さずに移行する
- 将来 `User` 配下共有へ進める場合の足場を残しつつ、まずは現在の `BusinessUnit` 境界に素直に乗せる

## 現状整理

現行実装では、銀行口座は専用モデルを持たない。

- 口座の実体は `sub_accounts` の1行
- 銀行口座かどうかは、親 `Account` が `その他の預金` であることで判定する
- 口座名は `SubAccount.name` に保存する
- その年の開始残高は `FiscalYear` の期首仕訳として表現する

つまり、現状は次の責務が1つの概念に混ざっている。

- 銀行口座という管理対象
- 会計上の補助科目
- 年度ごとの開始残高

## 問題

この構造だと、次の要件が入り始めた時に苦しくなる。

- 表示名、並び順、有効 / 無効を持ちたい
- 将来的に銀行名、支店名、口座種別、下4桁などを持ちたい
- 口座マスタと年度ごとの開始残高を分けたい
- `SubAccount` を銀行口座 UI の正本にしたくない

## 設計方針

### 1. 銀行口座の業務モデルを `BusinessUnit` 配下に新設する

初回実装では、銀行口座は `BusinessUnit` 配下の `BankAccount` として持つ。

```text
BusinessUnit
  -> BankAccount
      -> SubAccount
          -> JournalEntry
```

この形なら、既存の認可規約、会計境界、UI 前提にそのまま乗せやすい。

### 2. 会計の受け皿は `SubAccount` のまま残す

`BankAccount` は業務モデル、`SubAccount` は会計モデルとして役割を分ける。

- `BankAccount`
  - 一覧表示、表示名、並び順、有効 / 無効の正本
- `SubAccount`
  - 仕訳保存先の正本

### 3. 年度依存情報は口座本体に持たせない

銀行口座そのものは年度非依存の概念として扱う。

そのため、`bank_accounts` に `fiscal_year_id` は持たせない。

開始残高は当面、現行どおり `FiscalYear` の期首仕訳に反映する。

### 4. 将来共有は今は実装しない

将来的に同一ユーザーが複数事業で同じ実口座を使う可能性はあるが、初回実装では扱わない。

必要になった時点で、次のような分離へ発展させる余地を残す。

- `bank_accounts` を `user_bank_accounts` 相当に昇格する
- `business_unit_bank_accounts` を追加する

ただし、今回の設計書ではこの将来形を実装対象には含めない。

## 新しいモデル構成

### `bank_accounts`

最小構成は次を想定する。

- `id`
- `business_unit_id`
- `sub_account_id`
- `name`
- `display_name` nullable
- `sort_order`
- `is_active`
- timestamps

`deleted_at` は持たせない。

- 口座の利用停止は `is_active` で表現する
- soft delete は初回導入では扱わない

### 制約

- `bank_accounts.business_unit_id` は `business_units.id` を参照する
- `bank_accounts.sub_account_id` は `sub_accounts.id` を参照する
- `bank_accounts.sub_account_id` は一意
- `bank_accounts` の `business_unit_id + name` は複合一意

### 所有関係

```text
BusinessUnit 1 --- n BankAccount
BankAccount  1 --- 1 SubAccount
SubAccount   1 --- n JournalEntry
```

## モデル責務

### `BankAccount`

- 銀行口座の識別名を持つ
- 事業ごとの表示名を持てる
- 事業ごとの並び順と有効 / 無効を持てる
- 会計用の `SubAccount` へ1対1で紐づく
- `BusinessUnit` に属する

`BankAccount` は `App\Contracts\ResolvesBusinessUnit` を実装する。

これにより、既存の actor ガード規約に素直に乗せる。

### `SubAccount`

- 既存どおり、仕訳の保存先として使う
- 銀行口座のマスタ責務は持たない
- `BankAccount` から参照される会計受け皿として機能する

## 表示名の優先順位

表示規約は次で固定する。

- UI 表示は `bank_accounts.display_name`
- `display_name` が `null` または空文字列なら `bank_accounts.name`
- `sub_accounts.name` は会計用の受け皿名として扱い、通常 UI の主表示には使わない

口座名変更時の同期も自動では行わない。

- `BankAccount` の更新は業務モデル側だけを更新する
- `SubAccount.name` は会計参照の安定性を優先し、自動追従させない

## サービス分割方針

現行の `BankAccountRegistrationService` は次の責務を同時に持っている。

- `SubAccount` の作成
- その年の開始残高に対応する期首仕訳の更新

既存サービスとの棲み分けは次の通り。

- `OpeningEntryRegistrar`
  - 期首仕訳そのものの登録責務
- `OpeningBalanceRegistrationService`
  - 開業時点の開始残高入力を扱う既存サービス
- `OpeningBalanceUpdater`
  - 複数銀行口座の開始残高を束ねて既存の期首仕訳へ反映する新サービス

新設後は次の2サービスに分ける。

### `BankAccountCreator`

責務:

- `BusinessUnit` 配下に銀行口座を作成する
- 対応する `SubAccount` を作成する
- `BankAccount` を作成する

入力:

- `BusinessUnit`
- 口座名
- 表示名
- 並び順
- `?User $actor`

出力:

- `BankAccount`

認可 / 整合性:

- `authorizeBusinessUnitAccess($businessUnit, $actor, ...)` を必須とする
- `SubAccount` の作成は既存どおり `Account::addCustomSubAccount($name, $actor)` を通す
- 作成先の `SubAccount` は必ず `その他の預金` 配下であることをコード上で検証する
- 同一 `BusinessUnit` に対して同名 `BankAccount` が既に存在する場合は例外にせず既存レコードを再利用する
- `sort_order` が省略された場合は末尾追加とし、既存最大値の次を自動採番する

既存レコード探索順は次で固定する。

1. 同一 `BusinessUnit` に同名 `BankAccount` が存在する場合
   その `BankAccount` と紐づく `SubAccount` を再利用する
2. `BankAccount` は存在しないが、`その他の預金` 配下に同名 `SubAccount` が存在する場合
   その `SubAccount` を採用し、新規 `BankAccount` を関連付ける
3. 両方存在しない場合
   `Account::addCustomSubAccount($name, $actor)` で `SubAccount` を新規作成し、新規 `BankAccount` を作成する

この順序により、backfill 実施後に SetupWizard を再実行しても、既存 `SubAccount` と競合せずに `BankAccount` を補完できる。

### `OpeningBalanceUpdater`

責務:

- `FiscalYear` に対して複数口座分の開始残高をまとめて期首仕訳へ反映する
- 既存の期首仕訳があれば改訂する
- 無ければ新規作成する
- 複数口座を1回の改訂で束ね、貸方1行・借方N行の現行挙動を維持する

入力:

- `FiscalYear`
- `array<int, array{bank_account: BankAccount, opening_balance: int}>`
- `?User $actor`

出力:

- なし

更新規約:

- 複数口座を個別に N 回更新しない
- SetupWizard から渡された口座群を1回のサービス呼び出しで処理する
- 監査ログと `TransactionRevisor` の改訂は、銀行口座登録全体で1回にまとめる
- 入力配列が空の場合は `DomainException` を投げて拒否する
- 開始残高が `0` の口座は、新規作成時は期首仕訳に行を追加しない
- 既存の期首仕訳がある場合も、`0` の口座について既存借方行は削除しない

この規約により、現行 `BankAccountRegistrationService::register()` の「複数口座を1トランザクション・1期首仕訳に束ねる」挙動を保つ。

補足:

- 「一度登録した残高を後から 0 に修正したら期首から消すか」は今回のスコープ外とする
- 残高の下方修正 UI を追加する段階で、この更新規約は再検討する

## Todo / SetupWizard との関係

初期導入では、既存の Todo ベース入力を大きく変えない。

`wizard_bank_account` は従来どおり「口座名」と「その年のはじめの残高」を受け取る。

ただし内部実装は次の順にする。

1. `BankAccountCreator` で `BankAccount` 群と `SubAccount` 群を作成または再利用する
2. `OpeningBalanceUpdater` で `FiscalYear` の期首仕訳を1回だけ更新する
3. 成功したら Todo を完了にする

### トランザクション境界と失敗時の扱い

Todo 実行全体は1つの DB トランザクションで囲む。

- `BankAccountCreator`
- `OpeningBalanceUpdater`
- `Todo::markCompleted()`

は同一トランザクション内で実行する。

途中で失敗した場合は全体をロールバックし、`BankAccount` だけが残るといった中途半端な状態を作らない。

加えて、再実行の安全性のために次を保証する。

- 同一 `BusinessUnit` の同名 `BankAccount` は再作成せず既存を再利用する
- 同一入力での再実行は冪等に扱う

## 読み取り側の移行方針

初期段階では、保存時と仕訳時の参照は引き続き `sub_account_id` を使う。

一方で、一覧表示や選択肢生成などの読み取り側は順次 `BankAccount` 起点に切り替える。

### Phase 1

- 作成処理だけ新モデル経由にする
- 既存のフォーム・仕訳ロジックはほぼそのままにする

### Phase 2

- 銀行口座一覧の取得を `BankAccount` 起点にする
- 並び順や `is_active` を UI に反映できるようにする
- UI 文言は `lang/ja/*` に置き、画面実装は `resources/views/components/ui/*` の規約に従う

### Phase 3

- `その他の預金` 配下の `SubAccount` を直接銀行口座扱いしているコードを減らす
- 銀行口座のドメイン判断を `BankAccount` の存在有無へ寄せる
- 完了条件は、`getAccountByName('その他の預金')` 経由で銀行口座種別を判定している箇所が 0 件になることとする

## 書き込み側の `is_active` 規約

`is_active` は単なる表示フィルタではなく、書き込みガードにも使う。

- `bank_accounts.is_active = false` の口座は、新規取引入力の選択肢から除外する
- 既存仕訳が非活性口座にぶら下がること自体は許容するが、非活性化後の新規利用はさせない

## backfill 方針

単一 `BusinessUnit` 前提のため、backfill は比較的単純に行える。

手順は次を想定する。

1. `その他の預金` 配下の既存 `SubAccount` を取得する
2. 各 `SubAccount` に対して `bank_accounts` を1行作成する
3. `bank_accounts.name` には `sub_accounts.name` を入れる
4. `display_name` は `null` または `name` と同値で初期化する
5. `sort_order` と `is_active` は固定初期値で埋める

つまり、backfill は「既存の会計受け皿に業務メタ情報を後付けする」だけであり、所有境界の推論は不要である。

ただし、2026年8月11日時点では実利用未開始前提のため、必須ではない。

- backfill を行う場合も単純な `SubAccount -> BankAccount` 移行に留める
- backfill を省略する場合は `migrate:fresh` 相当で再構築してよい
- 実行前には、本番相当 DB で `その他の預金` 配下の `SubAccount` 件数と、実際に利用者が入力した銀行口座データの有無を確認する

## 非目標

今回の導入では、次は扱わない。

- `SubAccount` の廃止
- `User` 配下共有の実装
- 銀行明細インポート
- 銀行 API 連携
- 年度別口座状態の完全モデル化

## 実装順

最短の実装順は次の通り。

1. `bank_accounts` テーブルを追加する
2. `BankAccount` モデルを追加する
3. `BusinessUnit` / `SubAccount` に relation を追加する
4. `BankAccountCreator` を追加する
5. `OpeningBalanceUpdater` を追加する
6. `BankAccountTodoHandler` から新サービス群を呼ぶ
7. 読み取り側を `BankAccount` 起点へ順次置き換える
8. 必要なら `SubAccount -> BankAccount` の backfill を行う
9. 旧 `BankAccountRegistrationService` と関連テストを削除する

## テスト方針

最低限、次のテストを用意する。

- `BankAccountCreator` が `SubAccount` と `BankAccount` を同時に作る
- actor が他人の `BusinessUnit` に対して作成できない
- `BankAccountCreator` が `その他の預金` 配下以外への紐付けを拒否する
- 同じ `BusinessUnit` に対する同名口座の再実行時は既存 `BankAccount` を再利用する
- `OpeningBalanceUpdater` が複数口座を1つの期首仕訳として新規作成できる
- `OpeningBalanceUpdater` が既存の期首仕訳を1回の改訂で更新できる
- `OpeningBalanceUpdater` が `0` 残高の扱いを現行仕様どおり維持する
- `BankAccountTodoHandler` が新サービス群を通して完了する
- Todo 実行途中の失敗で全体がロールバックされる
- backfill を行う場合、既存 `SubAccount` から `BankAccount` が正しく生成される

## まとめ

今回の方針は、「まずは `BusinessUnit` 配下の `BankAccount` を導入し、`SubAccount` を会計受け皿として残す」である。

この形なら、既存コードの境界に素直に乗せながら、銀行口座 UI と会計補助科目の責務を分離できる。将来 `User` 配下共有が必要になった場合も、その時点で次の段階のモデル分離へ進めばよい。
