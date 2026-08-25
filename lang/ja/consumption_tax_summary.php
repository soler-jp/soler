<?php

return [
    'title' => '消費税集計',
    'description' => '申告書に転記する数字と、その根拠となる帳簿ベースの内訳を表示します。',

    'sections' => [
        'declare' => '申告書に転記する数字',
        'declare_lede' => '確定申告書・付表2-3 に転記する集計値です。',
        'breakdown' => '内訳（帳簿から辿る）',
        'breakdown_lede' => '上段の申告数字の根拠。税区分と金額区分別に集計しています。',
    ],

    'status' => [
        'reference_only' => '前提を含む参考値として表示しています。',
        'simulation_exempt' => 'この事業年度は免税事業者のため、シミュレーション表示です。',
    ],

    'no_summary' => '表示中の事業年度がありません。',
    'no_data' => '対象取引がありません。',
    'not_applicable' => '—',

    'payment' => [
        'heading' => '納付税額',
        'note' => '売上税額 − 仕入税額控除 → 100円未満切捨 → 地方消費税を加算',
        'national_tax' => '国税分',
        'national_tax_sub' => '差引税額',
        'local_tax' => '地方消費税',
        'local_tax_sub' => '22/78',
        'columns' => [
            'category' => '区分',
            'detail' => '内訳',
            'amount' => '金額',
        ],
        'rows' => [
            'sales_tax_national' => '売上に係る消費税額（国税分）',
            'input_tax_deduction' => '控除対象仕入税額',
            'national_tax_payable' => '差引税額（100円未満切捨）',
            'national_tax_refund' => '控除不足還付税額',
            'local_tax_base' => '課税標準（= 国税差引税額）',
            'local_tax_payable' => '納付額（100円未満切捨）',
            'local_tax_refund' => '還付額',
        ],
        'formulas' => [
            'sales_tax_national' => [
                'expression' => '= 売上税額合計 :sales × 78 ÷ 100 = :raw',
                'note' => '（1-2 の合計から国税相当を算出）',
            ],
            'input_tax_deduction' => [
                'expression' => '= 控除税額合計 :input × 78 ÷ 100 = :raw',
                'note' => '（1-3 の合計から国税相当を算出）',
            ],
            'national_tax_payable' => [
                'expression' => '= :sales − :input = :raw',
                'note' => '→ 100円未満切捨',
            ],
            'national_tax_refund' => [
                'expression' => '= :input − :sales = :raw',
            ],
            'local_tax_base' => [
                'expression' => '= 国税差引税額をそのまま転記',
            ],
            'local_tax_payable' => [
                'expression' => '= :base × 22 ÷ 78 = :raw',
                'note' => '→ 100円未満切捨',
            ],
            'local_tax_refund' => [
                'expression' => '= :base × 22 ÷ 78 = :raw',
            ],
            'total_payable' => [
                'expression' => '= 国税 :national + 地方 :local',
            ],
            'total_refund' => [
                'expression' => '= 国税 :national + 地方 :local',
            ],
        ],
        'total_payable' => '納付税額 合計',
        'total_refund' => '還付税額 合計',
    ],

    'sales_tax' => [
        'heading' => '売上に係る消費税額（割戻し計算）',
        'note' => '税込売上 → 課税標準額（千円未満切捨）→ 税率乗算',
        'columns' => [
            'rate' => '税率',
            'gross' => '税込売上',
            'taxable_transfer' => '課税資産の譲渡等の対価',
            'taxable_transfer_sub' => '(÷1.10 / ÷1.08)',
            'tax_base' => '課税標準額',
            'tax_base_sub' => '(千円未満切捨)',
            'sales_tax' => '消費税額',
            'sales_tax_sub' => '(× 0.1 / × 0.08)',
        ],
        'total' => '合計',
        'reduced_rate_label' => '軽減',
    ],

    'input_tax' => [
        'heading' => '控除対象仕入税額（積上げ計算）',
        'note' => '仕入 / 経費 / 固定資産の合算',
        'columns' => [
            'category' => '区分',
            'gross' => '税込',
            'tax' => '控除税額',
        ],
        'rows' => [
            'standard_rate' => '10% 課税仕入',
            'reduced_rate' => '8% 課税仕入',
            'transitional' => '経過措置対象の課税仕入',
        ],
        'total' => '合計',
    ],

    'sales_breakdown' => [
        'heading' => '売上の税区分別内訳',
        'columns' => [
            'category' => '区分',
            'gross' => '税込',
            'tax' => '消費税',
        ],
        'total' => '合計',
    ],

    'input_breakdown' => [
        'purchase_heading' => '仕入（商品仕入）の内訳',
        'expense_heading' => '経費の内訳',
        'fixed_asset_heading' => '固定資産の内訳',
        'note' => '税区分別サマリ + 金額区分 × インボイス区分 × 適用期間',
        'summary_columns' => [
            'category' => '区分',
            'gross' => '税込',
            'tax' => '消費税',
        ],
        'matrix_columns' => [
            'amount_class' => '金額区分',
            'invoice_class' => 'インボイス',
            'rule_period' => '期間',
            'rate' => '税率',
            'gross' => '税込',
            'tax' => '税額',
            'tax_used' => '控除税額',
            'deduction_rate' => '控除率',
        ],
        'total' => '合計',
    ],

    'amount_class' => [
        'below_ten_thousand_yen' => '1万円未満',
        'below_ten_thousand_yen_sub' => '少額特例',
        'at_or_above_ten_thousand_yen' => '1万円以上',
    ],

    'assumption_notes' => [
        'transitional_annual_cap' => '経過措置の年間累計上限（1億円）に達する可能性があります。',
        'small_purchase_business_requirement' => '少額特例は基準期間の課税売上高等の要件を満たす場合にのみ適用されます。',
    ],

    'drilldown' => [
        'title' => ':labels の内訳',
        'scope_labels' => [
            'sales' => '売上',
            'purchases' => '仕入',
            'expenses' => '経費',
            'fixed_assets' => '固定資産',
        ],
        'bucket_labels' => [
            'zero_rated' => '免税取引',
            'exempt' => '非課税取引',
            'out_of_scope' => '不課税取引',
        ],
        'invoice_class_labels' => [
            'not_applicable' => '制度開始前',
            'with_invoice' => 'Invoiceあり',
            'without_invoice' => 'Invoiceなし',
        ],
        'rule_period_labels' => [
            '2023-10-01_to_2026-09-30' => '2023-10-01〜2026-09-30',
            '2026-10-01_to_2028-09-30' => '2026-10-01〜2028-09-30',
            '2028-10-01_to_2030-09-30' => '2028-10-01〜2030-09-30',
            '2030-10-01_to_2031-09-30' => '2030-10-01〜2031-09-30',
            '2031-10-01_or_later' => '2031-10-01以降',
        ],
        'deduction_reason_labels' => [
            'invoice_class_full_deduction' => '全額控除',
            'pre_invoice_system' => '制度開始前',
            'small_purchase_special' => '少額特例',
            'transitional_measure' => '経過措置',
            'no_deduction' => '控除対象外',
        ],
        'close' => '閉じる',
        'empty' => '対象取引はありません。',
        'columns' => [
            'date' => '日付',
            'description' => '摘要',
            'counterparty' => '取引先',
            'account' => '勘定科目',
            'tax_type' => '税区分',
            'gross' => '税込',
            'tax' => '消費税',
        ],
        'total' => '合計',
    ],
];
