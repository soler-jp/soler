<?php

return [
    'tokens' => [
        'heading' => 'MCPアクセストークン',
        'description' => 'AIクライアントが Soler の会計データを参照するためのトークンを発行・失効します。',
        'selected_business_unit_warning' => '現在選択中の事業体がありません。MCPアクセストークンは事業体に紐づくため、先に対象の事業体を選択してください。',
        'plain_text' => [
            'heading' => '発行したトークン',
            'description' => 'この平文トークンは発行直後にしか表示されません。接続先へ登録する前に控えてください。',
        ],
        'issue' => [
            'heading' => '新しいトークンを発行',
            'no_business_unit_selected' => '事業体が未選択のため、年度スコープはまだ指定できません。',
            'no_fiscal_years' => '選択中の事業体に年度がまだありません。年度スコープを付けずに発行できます。',
            'scope_year_label' => ':year年度',
        ],
        'fields' => [
            'name' => '用途メモ',
            'name_help' => '例: Claude Desktop 検証用',
            'expires_at' => '有効期限',
            'expires_at_help' => '未設定なら期限なしです。',
            'scope_years' => '参照できる年度',
            'scope_years_help' => 'このトークンは :business_unit に紐づきます。参照を許可する年度だけを選びます。未選択ならこの事業体の全年度を許可します。',
            'scope_years_without_business_unit' => '事業体が未選択のため年度スコープは指定できません。',
        ],
        'actions' => [
            'issue' => 'トークンを発行',
            'issuing' => '発行しています...',
            'revoke' => '失効する',
        ],
        'messages' => [
            'issued' => 'MCPアクセストークンを発行しました。',
            'revoked' => 'MCPアクセストークンを失効しました。',
        ],
        'validation' => [
            'name_required' => '用途メモを入力してください。',
            'name_max' => '用途メモは255文字以内で入力してください。',
            'expires_at_date' => '有効期限は日付で指定してください。',
            'expires_at_after_or_equal' => '有効期限は今日以降の日付で指定してください。',
            'scope_years_in' => '参照年度は選択中の事業体に存在する年度から選んでください。',
            'business_unit_required' => 'アクセストークンを発行するには、対象の事業体を選択してください。',
        ],
        'connection' => [
            'heading' => '接続情報',
            'endpoint_label' => 'MCPエンドポイント',
            'header_label' => '認証ヘッダ',
            'description' => '接続先では Bearer トークンとして設定してください。初回接続後は一覧の最終使用日時で利用状況を確認できます。',
        ],
        'list' => [
            'heading' => '発行済みトークン',
            'empty' => 'まだトークンがありません。',
            'created_at' => '発行日時: :date',
            'columns' => [
                'name' => '用途',
                'business_unit' => '事業体',
                'scope' => '年度スコープ',
                'expires_at' => '有効期限',
                'last_used_at' => '最終使用',
                'status' => '状態',
                'actions' => '操作',
            ],
        ],
        'scope' => [
            'all' => 'すべての年度',
        ],
        'expires_at' => [
            'none' => '期限なし',
        ],
        'last_used_at' => [
            'never' => '未使用',
        ],
        'status' => [
            'active' => '有効',
            'expired' => '期限切れ',
            'revoked' => '失効済み',
        ],
    ],
];
