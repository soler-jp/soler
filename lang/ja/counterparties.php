<?php

return [
    'page_title' => '取引相手',

    'create' => [
        'title' => '取引相手を登録',
    ],

    'form' => [
        'due_on' => '期限 :date',
        'description' => '取引先名、登録番号、適格判定、メモをまとめて登録します。',
        'add_button' => '取引先を追加',
        'submit_button' => '取引先を登録する',
        'footer' => '登録後は一覧から編集・削除できます。',
    ],

    'list' => [
        'title' => '登録済み取引相手',
        'empty' => '取引相手はまだ登録されていません。',
        'usage_summary' => '取引: :transactions 件 / 定期プラン: :plans 件',
        'delete_confirm' => '削除すると元に戻せません。関連する取引の相手表示は空になります。',
    ],

    'fields' => [
        'counterparty' => '取引先',
        'name' => '名称',
        'registration_number' => 'インボイス登録番号',
        'qualification_status' => '適格判定',
        'notes' => 'メモ',
        'usage' => '利用状況',
        'actions' => '操作',
    ],

    'placeholders' => [
        'name' => '例: 株式会社サンプル',
        'registration_number' => '例: T1234567890123',
        'notes' => '相手先の特徴や取引条件などをメモできます',
    ],

    'qualification_status' => [
        'unknown' => '未確認',
        'qualified' => '適格',
        'non_qualified' => '非適格',
    ],

    'help' => [
        'qualification_status' => '一度「適格」「非適格」に確定した後は「未確認」には戻せません。',
    ],

    'actions' => [
        'create' => '登録',
        'edit' => '編集',
        'update' => '更新',
        'cancel' => 'キャンセル',
        'delete' => '削除',
        'delete_confirm' => '削除する',
        'view_transactions' => '取引を見る',
        'hide_transactions' => '取引を隠す',
    ],

    'transactions' => [
        'title' => ':name の取引一覧（:year 年度）',
        'empty' => 'この取引相手の当年度の登録済み取引はありません。',
        'headers' => [
            'date' => '日付',
            'description' => '摘要',
            'debit' => '借方',
            'credit' => '貸方',
            'amount' => '金額',
        ],
    ],

    'notices' => [
        'created' => '取引相手を登録しました。',
        'updated' => '取引相手を更新しました。',
        'deleted' => '取引相手を削除しました。',
    ],

    'validation' => [
        'counterparties_required' => '取引先を1件以上入力してください。',
        'name_required' => '取引先名を入力してください。',
        'name_duplicated_in_input' => '同じ名称が入力内で重複しています。',
        'name_duplicated' => '同じ名称の取引相手がすでに登録されています。',
        'registration_number_invalid' => 'インボイス登録番号は T から始まる 13 桁の数字（または 13 桁の数字のみ）で入力してください。',
        'registration_number_max' => 'インボイス登録番号は20文字以内で入力してください。',
        'qualification_status_required' => '適格判定を選択してください。',
        'qualification_status_invalid' => '選択した適格判定が不正です。',
        'qualification_unknown_forbidden' => '一度「適格」「非適格」に確定した後は「未確認」には戻せません。',
    ],
];
