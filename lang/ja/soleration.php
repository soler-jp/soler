<?php

return [
    /*
    | Transaction Soleration のパターンごとの翻訳文。
    | プレースホルダは以下を使う:
    |   :amount           - 金額 (number_format 済み文字列, 税込)
    |   :net              - 差引後の受取額
    |   :withheld         - 源泉徴収額
    |   :location         - お金のありか (SubAccount::displayName())
    |   :item             - 経費・仕入の対象 (SubAccount::displayName())
    |   :source           - 資金の出所 (credit 側の SubAccount::displayName())
    |   :destination      - 資金の入り先 (debit 側の SubAccount::displayName())
    |   :total            - 合計支払額 (家事按分)
    |   :business_amount  - 事業分の金額 (家事按分)
    */
    'patterns' => [
        // credit 売上 / debit 単一の資金ありか (現金 / 口座 / 事業主借 など)
        'revenue_received' => ':amount円の売上を:locationで受け取りました。',

        // credit 売上 / debit 売掛金
        'revenue_on_credit' => ':amount円の売上を計上しました。代金はまだ受け取っていません。',

        // credit 売上 / debit 資金ありか + 事業主貸/源泉徴収
        'revenue_with_withholding' => ':amount円の売上のうち、源泉徴収で:withheld円が差し引かれ、:net円を:locationで受け取りました。',

        // debit 経費 or 仕入 / credit 単一の資金ありか (現金 / 口座 / 事業主借 など)
        'expense_paid' => ':itemとして:amount円を:locationで支払いました。',

        // debit 経費 or 仕入 / credit 未払金 or 買掛金
        'expense_on_credit' => ':amount円の:itemを計上しました。代金はまだ支払っていません。',

        // debit 資金ありか / credit 売掛金
        'receivable_settlement' => 'まだ受け取ってなかった:amount円を:locationで受け取りました。',

        // debit 未払金 or 買掛金 / credit 資金ありか
        'payable_settlement' => 'まだ支払っていなかった:amount円を:locationから支払いました。',

        // 収益・費用・債権債務を含まない資金移動
        // (口座間 / 個人→事業 (事業主借) / 事業→個人 (事業主貸) を統合)
        'fund_transfer' => ':sourceから:destinationへ:amount円を移動しました。',

        // 家事按分: credit 単一の支払手段 / debit 経費 + 事業主貸 (家事分)
        'household_allocation' => ':sourceから:total円を支払い、そのうち:business_amount円を:itemとして経費にしました。',
    ],

    // どのパターンにも当てはまらない場合の安全な文。
    'fallback' => [
        'summary' => ':dateに、合計:amount円の取引が記録されています。詳細は仕訳をご確認ください。',
    ],
];
