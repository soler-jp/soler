<?php

return [
    'page_title' => 'Soler Sandbox',
    'eyebrow' => 'Soler Sandbox',
    'headline' => 'Soler Sandbox',
    'subheadline' => 'まっさらな状態から始めるか、サンプルデータが入ったシナリオを選んで、すぐに Soler を試せます。',
    'limits' => '同時 5 セッション / 1 日 5 発行 / 1 IP からの同時発行は 1 まで',
    'cta' => 'このシードで始める',
    'cta_disabled' => '本日の枠は終了しました',
    'card_points_title' => 'この Sandbox でできること',
    'card_point_1' => '会計の基本ガイドを最初から体験',
    'card_point_2' => 'Setup Wizard の導線をそのまま確認',
    'card_point_3' => '3 時間後に自動でアクセス終了',
    'availability_heading' => '発行状況',
    'availability_open' => '現在発行できます。',
    'availability_closed' => '現在は発行できません。',
    'user_name' => 'Sandbox User',
    'card_number_label' => 'SEED',
    'card_cta_hint' => '3 時間の使い切り環境が発行されます',

    'steps' => [
        'title' => '試用の流れ',
        'items' => [
            [
                'title' => 'シードを選ぶ',
                'body' => '体験したい状態をカードから 1 つ選びます。',
            ],
            [
                'title' => '1 クリックで発行',
                'body' => 'メール登録なしで、すぐに Sandbox に入れます。',
            ],
            [
                'title' => 'そのまま試す',
                'body' => 'ダッシュボードや Setup Wizard を実データ感覚で操作できます。',
            ],
        ],
    ],

    'notice' => [
        'line_1' => 'Sandboxには実データを入力しないでください。',
        'line_2' => 'Sandboxは、Solerの画面や操作の流れを試すための環境です。',
        'line_3' => '表示される金額、集計結果、帳票の内容は、実際の申告・経理には利用しないでください。',
    ],

    'banner' => [
        'remaining_time' => '残り :hoursh :minutesm',
        'notice' => 'このデータは 3 時間後にアクセスできなくなります。',
    ],

    'expired' => [
        'eyebrow' => 'Sandbox Session',
        'title' => 'Sandbox セッションが終了しました',
        'session_finished' => '3 時間が経過したため、このセッションは終了しました。',
        'data_notice' => 'データは Sandbox 上に残りますが、本人が再アクセスする手段はありません。',
        'back_to_top' => 'Sandbox トップへ戻る',
    ],

    'errors' => [
        'invalid_seed_type' => '選択されたシード種別が不正です。',
        'active_sessions_limit_reached' => '現在利用中の Sandbox が上限に達しています。',
        'daily_issue_limit_reached' => '本日の Sandbox 発行枠は終了しました。',
        'active_sessions_per_ip_limit_reached' => '同一 IP から同時に利用できる Sandbox は 1 つまでです。',
        'issues_per_ip_per_day_limit_reached' => '同一 IP からの 24 時間以内の Sandbox 発行は 3 回までです。',
        'temporarily_unavailable' => 'Sandbox の発行処理が混み合っています。少し待ってから再度お試しください。',
    ],

    'seeds' => [
        'pre_init' => [
            'name' => '初期化前',
            'description' => '会計の基本ガイドと Setup Wizard を最初から試せる、導入前のまっさらな状態です。',
            'business_unit_name' => 'Sandbox 事業',
        ],
        'initialized' => [
            'name' => '初期セットアップなしで始める',
            'description' => '初期設定が完了した状態で、発行後すぐにダッシュボードや日々の入力画面を試せます。',
            'business_unit_name' => 'Sandbox 事業（セットアップ済み）',
        ],
    ],
];
