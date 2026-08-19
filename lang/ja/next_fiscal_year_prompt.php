<?php

return [
    'heading' => ':year年度の会計を始めますか？',
    'description' => '現在の会計年度は :current_year年度です。翌年度（:next_year年度）を作成して、そちらに切り替えることができます。作成後も :current_year年度に戻ることができます。',
    'start_button' => ':year年度の会計を始める',
    'confirm_dialog' => [
        'title' => ':year年度をどの区分で始めますか？',
        'taxable' => '課税業者',
        'tax_exempt' => '免税業者',
        'submit' => ':label として :year 年の記帳をする',
        'submit_placeholder' => '税区分を選んでください',
        'cancel' => 'キャンセル',
        'notice' => [
            'to_taxable' => [
                'summary' => ':current_year年は免税事業者でした。:next_year年を課税事業者として登録します。',
                'body' => "課税事業者になる理由によって必要な手続が異なります。\n任意に課税事業者を選択する場合は、原則として:current_year年12月31日までに「消費税課税事業者選択届出書」の提出が必要です。",
                'link_text' => '国税庁：消費税課税事業者選択届出手続',
            ],
            'to_tax_exempt' => [
                'summary' => ':current_year年は課税事業者でした。:next_year年を免税事業者として登録します。',
                'body' => "「消費税課税事業者選択届出書」を提出して課税事業者となっていた場合、免税事業者へ戻るには、原則として:current_year年12月31日までに「消費税課税事業者選択不適用届出書」の提出が必要です。\nまた、課税事業者を選択してから一定期間は免税事業者へ戻れない場合があります。",
                'link_text' => '国税庁：消費税課税事業者選択不適用届出手続',
            ],
        ],
    ],
];
