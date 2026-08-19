<?php

return [
    'title' => '固定費を登録',
    'template_sub' => ':account として登録されます',
    'other' => [
        'title' => 'その他（自分で経費の種類を選ぶ）',
        'subtitle' => '上のテンプレートに当てはまらない固定費を登録します。',
    ],
    'fields' => [
        'name' => '名称',
        'credit_sub_account_id' => '支払方法',
        'debit_sub_account_id' => '経費の種類',
        'amount' => '金額（税込）',
        'tax_type' => '消費税',
        'interval' => '頻度',
        'day_of_month' => '支払予定日',
        'month_of_year' => '支払予定月',
        'start_month_type' => '支払月',
        'business_ratio' => '事業割合',
    ],
    'help' => [
        'amount' => '支払った金額を入力するときに変更できます。',
        'business_ratio' => '事業で使う割合を 1〜100 で入力します。空欄なら 100% 扱いです。',
    ],
    'actions' => [
        'submit' => '固定費を登録する',
    ],
    'messages' => [
        'created' => '定期取引を登録しました。',
        'error' => '登録中にエラーが発生しました。もう一度お試しください。',
    ],
];
