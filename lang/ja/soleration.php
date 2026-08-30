<?php

return [
    /*
    | Transaction Soleration のパターンごとの翻訳文。
    | プレースホルダは以下を使う:
    |   :amount   - 金額 (number_format 済み文字列, 税込)
    |   :net      - 差引後の受取額
    |   :withheld - 源泉徴収額
    |   :location - お金のありか (SubAccount::displayName())
    */
    'patterns' => [
        // credit 売上 / debit 単一の資金ありか (現金 / 口座 / 事業主借 など)
        'revenue_received' => ':amount円の売上を:locationで受け取りました。',

        // credit 売上 / debit 売掛金
        'revenue_on_credit' => ':amount円の売上を計上しました。代金はまだ受け取っていません。',

        // credit 売上 / debit 資金ありか + 事業主貸/源泉徴収
        'revenue_with_withholding' => ':amount円の売上のうち、源泉徴収で:withheld円が差し引かれ、:net円を:locationで受け取りました。',
    ],

    // どのパターンにも当てはまらない場合の安全な文。
    'fallback' => [
        'summary' => ':dateに、合計:amount円の取引が記録されています。詳細は仕訳をご確認ください。',
    ],
];
