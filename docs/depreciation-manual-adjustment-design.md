# Depreciation Manual Adjustment Design

このドキュメントは、`DepreciationEntry` の金額を年度単位で手動調整できるようにするための設計メモである。

主な背景は、四捨五入による1円ズレを実務上の要請で当年度だけ差し替えたい、といったケースへの対応である。ユーザーが金額を直接編集できるようにしつつ、翌年度以降の残高計算が調整結果と食い違わないようにすることを目的とする。

前提として [Fixed Asset Design](fixed-asset-design.md) の初版スコープ（車両運搬具・定額法・straight_line 限定）に従う。

## 目的

- 特定年度の `DepreciationEntry` を手動で調整できる導線を用意する
- 手動調整が翌年度以降の未償却残高に正しく反映されるようにする
- 手動調整が「自動再計算」で意図せず上書きされないようにする
- 最終年度の残存簿価1円までの帳尻ロジックと衝突しないようにする

## 現状の問題

現行の `DepreciationService` は、償却スケジュールを常に取得日から再計算している。

- `calculateEndingUndepreciatedBalance(FixedAsset, FiscalYear)` は `calculateDepreciationScheduleUntilFullyDepreciated($asset)` を呼び、指定年度の `ending_balance` を返す
- `calculateOpeningBalanceFor(FixedAsset, FiscalYear)` も同じ schedule から前年度の `ending_balance` を取り出す

このため、`DepreciationEntry` の金額を直接編集しても、次年度の残高計算にはまったく伝播しない。翌年度の期首残高は「取得価額 − 純粋計算による累計償却額」で決まり、当年度の1円調整はそこに残らない。

結果として、

- 途中年度で 1 円足したり引いたりしても、次年度の期首残高がその分だけ計算値からズレる
- 最終年度の残存簿価1円までの帳尻計算が、実績（保存済み Entry）と噛み合わなくなる

## 設計方針

### 1. `DepreciationEntry` を「確定した実績」として扱う

「保存済みの `DepreciationEntry` は、その年度に起きた事実」として扱うようスケジュール計算の意味を切り替える。

- 過去年度（当年度より前で、すでに `DepreciationEntry` が存在する年度）は、保存されている `total_amount` / `deductible_amount` を実績として採用する
- 当年度以降は、直前年度の期末未償却残高を起点として計算で埋める

これにより、任意の年度における手動調整は、翌年度の期首残高に自然に伝播する。1円のズレは翌年度以降の計算で吸収され、最終年度の残存簿価1円までのロジックもそのまま成立する。

### 2. 手動調整のマーク

自動再計算・再生成の対象から外すため、`DepreciationEntry` に `is_manually_adjusted`（boolean, default `false`）を追加する。

- ユーザーが金額を編集して保存したときに `true` にする
- `prepareEntriesFor()` や再生成系の処理は、`is_manually_adjusted = true` の Entry を上書きしない
- 記帳済み（`transaction_id != null`）の Entry は従来通り上書きしない

「実績として扱う」判定は次のいずれかを満たす Entry とする。

- `transaction_id != null`（記帳済み）
- `is_manually_adjusted = true`（手動調整済み・未記帳）
- それ以外の保存済み Entry（自動生成された未記帳の見込み）は、必要に応じて再計算で上書きしてよい

### 3. スケジュール計算の入口を再構成

`calculateDepreciationScheduleUntilFullyDepreciated($asset)` を「純関数的な取得日からの計算」から「保存済み Entry を実績として取り込む roll-forward 計算」に変更する。

擬似コード:

```text
schedule = []
opening_balance = fixed_asset.acquisition_cost
for year in acquisition_year .. fully_depreciated_year:
    entry = depreciation_entries.where(fiscal_year.year = year).first()
    if entry != null and entry は実績として扱う:
        total = entry.total_amount
        deductible = entry.deductible_amount
    else:
        total = 通常の計算(opening_balance, months, rate)
        deductible = total * business_usage_ratio
    ending_balance = opening_balance - total
    ending_balance = 最終年度なら残存簿価1円に丸める
    schedule[year] = { total, deductible, opening_balance, ending_balance }
    opening_balance = ending_balance
```

`calculateEndingUndepreciatedBalance` / `calculateOpeningBalanceFor` はこの schedule を参照するので、内部変更のみで挙動が更新される。

## モデル・スキーマ影響

### `depreciation_entries` に追加するカラム

- `is_manually_adjusted` : boolean, default `false`, NOT NULL

`business_usage_ratio` / `deductible_amount` / `total_amount` / `ordinary_amount` はすでに保存カラムなので、追加は不要。

### `DepreciationEntry` モデル

- `$fillable` に `is_manually_adjusted` を追加する
- `$casts` に `'is_manually_adjusted' => 'boolean'` を追加する
- 「実績として扱うか」を判定する簡単なメソッドを用意する（例: `isFactual(): bool`）

### `DepreciationService`

- `calculateDepreciationScheduleUntilFullyDepreciated()` を roll-forward 版に置き換える
- 未記帳 Entry の再計算 / 補完系（`prepareEntriesFor()` など）は、`isFactual()` な Entry をスキップする
- 手動調整のための public API を追加する
  - 例: `adjustEntry(DepreciationEntry $entry, array $amounts, User $actor): void`
  - `authorizeBusinessUnitAccess()` を通す
  - 記帳済み Entry は編集不可とする
  - 保存時に `is_manually_adjusted = true` を立てる
  - `deductible_amount` はユーザー入力を優先するが、未指定なら `total_amount × business_usage_ratio` から再導出する

## 業務ルール

- 手動調整は「未記帳の `DepreciationEntry` に対してのみ」許可する
- 記帳済み Entry の金額修正は、既存の仕訳訂正フロー（[Journal Revision Design](journal-revision-design.md)）に委ねる
- 手動調整によって未償却残高が負になるような入力は拒否する
- 手動調整済みの Entry を後から自動再生成しても、上書きされない

## 表示・UI 方針

- 減価償却プレビュー画面で、当年度の未記帳 Entry に対して金額編集フォームを提供する
- 手動調整済みの Entry には「手動調整」バッジを表示する
- 編集フォームは `total_amount` を入力対象とし、`deductible_amount` は事業使用割合から自動再計算する
- 詳細な事業使用割合の変更は既存の `postWithRatio()` フローが担うため、金額調整とは分離する

## テスト観点

- 取得年度〜完了年度までの schedule が、保存済み Entry を実績として使うようになったことを検証する
- 中間年度に `is_manually_adjusted = true` の Entry を作った場合、翌年度以降の `ending_balance` / `opening_balance` が調整後の値から連鎖することを検証する
- 手動調整済み Entry は `prepareEntriesFor()` や再計算で上書きされないことを検証する
- 記帳済み Entry を手動調整しようとしたとき拒否されることを検証する
- 最終年度の残存簿価1円までの帳尻が、手動調整の有無にかかわらず維持されることを検証する
- 認可ガード規約に従い、他 `BusinessUnit` の `DepreciationEntry` を調整できないことを検証する

## トレードオフ

- スケジュール計算が「取得日からの純関数」ではなくなり、DB 状態に依存する
  - ただし、[Fixed Asset Design](fixed-asset-design.md) の想定どおり `DepreciationEntry` は「その年度に起きた事実」を保持するモデルなので、意味論としては自然
- 「手動調整で意図的に残存簿価を早く食い潰す」ような入力もできてしまう
  - 未償却残高が負になる入力を拒否するバリデーションで抑える
- 再計算の意味が変わることによる既存テストへの影響がある
  - schedule を実績ベースに切り替えるタイミングで既存テストを合わせて更新する

## 将来的な拡張

- 手動調整の履歴（誰がいつ何を調整したか）は [Audit Log Design](audit-log-design.md) の枠組みで別途扱う
- 特別償却額（`special_amount`）を初版で扱うようになったら、金額調整フォームにも項目を追加する
- 定率法など他の償却方法へ拡張する場合も、roll-forward 方式ならそのまま流用できる

## 実装優先順

1. `depreciation_entries.is_manually_adjusted` の migration とモデル対応
2. `calculateDepreciationScheduleUntilFullyDepreciated()` を roll-forward 版に置き換える
3. `prepareEntriesFor()` / 再計算系が実績 Entry をスキップするよう修正
4. `DepreciationService::adjustEntry()` を追加
5. 減価償却プレビュー画面に金額編集フォームを追加
6. 「手動調整」バッジ表示と、記帳フロー側での区別
