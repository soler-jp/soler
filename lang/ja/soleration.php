<?php

return [
    /*
    | Transaction Soleration のパターンごとの翻訳文。
    | プレースホルダは以下を使う:
    |   :amount   - 金額 (number_format 済み文字列, 税込)
    |   :location - お金のありか (SubAccount::displayName())
    */
    'patterns' => [
        // debit 現金 / credit 売上
        'cash_sale' => ':amount円の売上を:locationで受け取りました。',
    ],

    // どのパターンにも当てはまらない場合の安全な文。
    'fallback' => [
        'summary' => ':dateに、合計:amount円の取引が記録されています。詳細は仕訳をご確認ください。',
    ],
];
