<?php

return [
    'title' => '入出金の場所',
    'description' => '銀行口座・クレジットカード・現金の管理場所を登録します。登録した名称は、取引入力時の選択肢として使われます。',
    'registered_title' => '登録済みの名称',
    'registered_empty' => 'まだ登録はありません。',
    'save_button' => '登録する',
    'add_item' => '行を追加',
    'remove_item' => 'この行を削除',
    'notices' => [
        'saved' => ':label を登録しました。',
    ],
    'sections' => [
        'business_bank' => [
            'title' => '事業用の銀行口座',
            'short' => '事業用銀行口座',
        ],
        'private_bank' => [
            'title' => 'プライベートの銀行口座',
            'short' => 'プライベート銀行口座',
        ],
        'business_cash' => [
            'title' => '事業用の現金',
            'short' => '事業用現金',
        ],
        'private_cash' => [
            'title' => 'プライベートの現金',
            'short' => 'プライベート現金',
        ],
        'business_credit_card' => [
            'title' => '事業用のクレジットカード',
            'short' => '事業用クレジットカード',
        ],
        'private_credit_card' => [
            'title' => 'プライベートのクレジットカード',
            'short' => 'プライベートクレジットカード',
        ],
    ],
];
