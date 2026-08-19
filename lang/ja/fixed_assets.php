<?php

return [
    'panel' => [
        'title' => '固定資産',
        'sections' => [
            'list' => '固定資産一覧',
            'new' => '新規登録',
            'edit' => '編集',
        ],
        'notes' => [
            'straight_line_only' => '※ 定額法しかサポートしていません',
        ],
        'empty' => 'まだ固定資産は登録されていません。',
        'category_advanced' => 'その他',
        'tabs' => [
            'all' => '全て',
        ],
    ],

    'list' => [
        'columns' => [
            'current_year_depreciation_amount' => '今年の償却金額',
            'name' => '名称',
            'category' => '区分',
            'acquisition_date' => '取得日',
            'acquisition_cost' => '取得価額',
            'status' => '状態',
        ],
        'depreciation' => [
            'columns' => [
                'percent' => '事業使用割合',
                'deductible_preview' => '経費計上金額',
            ],
            'post_button' => ':amountを経費として登録',
            'post_button_fallback' => '経費として登録',
            'posting' => '登録しています...',
            'posted_short' => '計上済み',
            'edit_start' => '修正する',
            'edit_submit' => '経費の金額を:amountに修正',
            'edit_submit_fallback' => '経費の金額を修正',
            'edit_cancel' => 'キャンセル',
            'updating' => '修正しています...',
            'invalid_percent' => '割合は 0 〜 100 の数値で入力してください。',
            'success' => ':name の減価償却費を計上しました。',
        ],
        'status' => [
            'disposed' => '除却済',
            'in_use' => '使用中',
        ],
        'actions' => [
            'edit' => '修正',
            'cancel_edit' => 'キャンセル',
            'show_detail' => '詳細',
            'hide_detail' => '閉じる',
        ],
        'schedule' => [
            'heading' => '償却スケジュール',
            'columns' => [
                'year' => '年 (月数)',
                'calc_amount' => '計算償却費',
                'calc_ending' => '計算未償却残高',
                'actual_amount' => '反映償却費',
                'opening_balance' => '期首金額',
                'ordinary_amount' => '普通償却',
                'special_amount' => '割増償却',
                'business_usage_percent' => '事業使用割合',
                'deductible_amount' => '経費算入額',
                'ending_balance' => '残高',
                'actions' => '',
            ],
            'year_with_months' => ':year 年 (:months ヶ月)',
            'acquisition_row' => '取得時 (:date)',
            'manually_adjusted_badge' => '手動調整',
            'opening_override_badge' => '期首上書き',
            'edit' => [
                'start' => '編集',
                'submit' => '保存',
                'cancel' => 'キャンセル',
                'posted_notice' => 'この明細は既に記帳されています。保存すると既存の仕訳を無効化し、新しい仕訳で再記帳します。',
            ],
        ],
        'details' => [
            'category' => '区分',
            'first_registration_date' => '初年度登録日',
            'tax_type' => '消費税区分',
            'description' => '取得仕訳の適用',
            'payment_account' => '支払元',
        ],
    ],

    'units' => [
        'yen' => '円',
        'months' => 'ヶ月',
        'percent' => '%',
    ],

    'fields' => [
        'name' => '名称',
        'acquisition_date' => '取得日',
        'first_registration_date' => '初年度登録日',
        'gross_amount' => '税込価格',
        'tax_type' => '消費税区分',
        'tax_amount' => '消費税額',
        'taxable_amount' => '税抜価格',
        'useful_life' => '耐用月数',
        'asset_account' => '計上先',
        'payment_account' => '支払元',
        'description' => '取得仕訳の摘要',
    ],

    'placeholders' => [
        'description' => '省略時は「名称 を取得」',
        'tax_type' => '消費税区分を選択',
    ],

    'actions' => [
        'confirm' => '入力内容を確認',
        'submit' => 'この内容で登録する',
        'submit_edit' => 'この内容で更新する',
        'back' => '戻って修正',
    ],

    'confirm' => [
        'heading' => 'この内容で登録します',
        'heading_edit' => 'この内容で更新します',
        'past_acquisition_badge' => '取得日が期首より前 (過年度取得として登録)',
        'labels' => [
            'category' => 'カテゴリ',
            'name' => '名称',
            'acquisition_date' => '取得日',
            'first_registration_date' => '初年度登録日',
            'gross_amount' => '税込価格',
            'tax_type' => '消費税区分',
            'tax_amount' => '消費税額',
            'taxable_amount' => '税抜価格',
            'payment' => '支払元',
            'asset_account' => '計上先',
            'useful_life' => '耐用月数',
            'description' => '摘要',
        ],
    ],

    'messages' => [
        'registered' => '固定資産を登録しました。',
        'registration_failed' => '固定資産の登録に失敗しました',
        'updated' => '固定資産を更新しました。',
        'update_failed' => '固定資産の更新に失敗しました',
        'not_editable' => 'この固定資産は仕訳や手動調整が紐付いているため編集できません。',
        'acquisition_revised_reason' => '固定資産の編集による取得仕訳の再作成',
        'opening_transfer_registered' => '期首残高として計上しました。',
        'opening_transfer_failed' => '期首残高の計上に失敗しました',
        'adjusted' => '減価償却明細を更新しました。',
        'adjust_failed' => '減価償却明細の更新に失敗しました',
    ],

    'opening_transfer' => [
        'not_booked_label' => '未計上',
        'prompt' => '今年の資産としてまだ計上されていません。計上しますか？',
        'confirm_heading' => '今年の帳簿に組み込みます',
        'confirm_labels' => [
            'name' => '名称',
            'acquisition_date' => '取得日',
            'first_registration_date' => '初年度登録日',
            'opening_balance' => '今年の初日の価格',
        ],
        'actions' => [
            'start' => '計上する',
            'inline_start' => '今年の帳簿に組み込む',
            'submit' => '今年の帳簿に組み込む',
            'cancel' => 'キャンセル',
        ],
    ],

    'auto_description' => ':name を取得',
];
