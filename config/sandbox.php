<?php

return [
    // このサーバーで Sandbox 機能を有効化するか。専用サーバーだけ true にする。
    // 本番/pre-alpha サーバーでは false のままにして、Sandbox ルート自体を登録しない。
    'enabled' => filter_var(env('SANDBOX_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'pre_alpha_url' => env('SANDBOX_PRE_ALPHA_URL', env('APP_URL', '/')),

    'session_lifetime_hours' => 3,

    'limits' => [
        'active_sessions' => 5,
        'daily_issues' => 5,
        'active_sessions_per_ip' => 1,
        'issues_per_ip_per_day' => 3,
    ],
];
