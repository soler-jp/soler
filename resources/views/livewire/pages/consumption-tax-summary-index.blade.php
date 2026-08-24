@php
    $paymentGeneral = $summary['payment_calculations']['general'] ?? null;
    $salesTaxCalculation = $summary['sales_tax_calculation'] ?? null;
    $inputTaxDeduction = $summary['input_tax_deduction'] ?? null;
    $salesSummary = $summary['sales']['summary'] ?? null;
    $purchaseMatrix = $summary['purchases']['matrix'] ?? null;
    $expenseMatrix = $summary['expenses']['matrix'] ?? null;
    $fixedAssetMatrix = $summary['fixed_assets']['matrix'] ?? null;
    $applicabilityStatus = $summary['applicability']['status'] ?? null;
    $assumptionNotes = $paymentGeneral['assumption_notes'] ?? [];

    $formatSignedAmount = static fn (int $amount): string => $amount < 0
        ? '△ '.number_format(abs($amount))
        : number_format($amount);

    $rulePeriodLabel = static function (?array $row): string {
        $label = $row['rule_period_label'] ?? null;

        return $label === null || $label === '' ? '—' : $label;
    };

    $deductionRateLabel = static function (?int $rate): string {
        return $rate === null ? '—' : $rate.'%';
    };

    $matrixByAmountClass = static fn (?array $matrix) => collect($matrix['rows'] ?? [])
        ->groupBy('amount_class');

    $expandRateRows = static function (array $row): array {
        $rateRows = [];
        if ($row['standard_rate']['gross_amount'] > 0 || $row['standard_rate']['tax_amount'] > 0) {
            $rateRows[] = [
                'label' => '10%',
                'gross' => (int) $row['standard_rate']['gross_amount'],
                'tax' => (int) $row['standard_rate']['tax_amount'],
                'tax_used' => $row['standard_rate']['tax_amount_used'] ?? 0,
            ];
        }
        if ($row['reduced_rate']['gross_amount'] > 0 || $row['reduced_rate']['tax_amount'] > 0) {
            $rateRows[] = [
                'label' => '8%',
                'gross' => (int) $row['reduced_rate']['gross_amount'],
                'tax' => (int) $row['reduced_rate']['tax_amount'],
                'tax_used' => $row['reduced_rate']['tax_amount_used'] ?? 0,
            ];
        }
        if ($rateRows === []) {
            $rateRows[] = ['label' => '10%', 'gross' => 0, 'tax' => 0, 'tax_used' => 0];
        }

        return $rateRows;
    };

    $countGroupSubRows = static function (\Illuminate\Support\Collection $groupRows) use ($expandRateRows): int {
        return (int) $groupRows->sum(fn (array $row): int => count($expandRateRows($row)));
    };

    $paymentFormulaLines = static function (string $key, array $params = []): array {
        $base = "consumption_tax_summary.payment.formulas.{$key}";
        $lines = [__("{$base}.expression", $params)];
        if (trans()->has("{$base}.note")) {
            $lines[] = __("{$base}.note", $params);
        }

        return $lines;
    };

    $matrixTaxableTotals = static function (array $matrix): array {
        $rows = collect($matrix['rows'] ?? []);

        return [
            'gross' => (int) $matrix['standard_rate']['gross_amount'] + (int) $matrix['reduced_rate']['gross_amount'],
            'tax' => (int) $matrix['standard_rate']['tax_amount'] + (int) $matrix['reduced_rate']['tax_amount'],
            'tax_used' => (int) $rows->sum(fn (array $row): int => (int) ($row['standard_rate']['tax_amount_used'] ?? 0)
                + (int) ($row['reduced_rate']['tax_amount_used'] ?? 0)
            ),
        ];
    };

    $taxBucketDescriptor = static function (string $scope, string $key): ?array {
        return match ($key) {
            'standard_rate' => [
                'scope' => $scope,
                'tax_type' => [
                    $scope === 'sales'
                        ? \App\Models\JournalEntry::TAX_TYPE_TAXABLE_SALES_10
                        : \App\Models\JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                    $scope === 'sales'
                        ? \App\Models\JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10
                        : \App\Models\JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
                ],
            ],
            'reduced_rate' => [
                'scope' => $scope,
                'tax_type' => [
                    $scope === 'sales'
                        ? \App\Models\JournalEntry::TAX_TYPE_TAXABLE_SALES_8
                        : \App\Models\JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
                ],
            ],
            'tax_exempt' => [
                'scope' => $scope,
                'tax_type' => [\App\Models\JournalEntry::TAX_TYPE_ZERO_RATED],
            ],
            'non_taxable' => [
                'scope' => $scope,
                'tax_type' => [\App\Models\JournalEntry::TAX_TYPE_EXEMPT],
            ],
            'out_of_scope' => [
                'scope' => $scope,
                'tax_type' => [\App\Models\JournalEntry::TAX_TYPE_OUT_OF_SCOPE, null],
            ],
            default => null,
        };
    };

    $purchaseMatrixRowDescriptor = static function (array $row, array $rateRow): ?array {
        $taxTypes = match ($rateRow['label']) {
            '10%' => [
                \App\Models\JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                \App\Models\JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
            ],
            '8%' => [\App\Models\JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8],
            default => [],
        };

        if ($taxTypes === []) {
            return null;
        }

        return array_filter([
            'scope' => 'purchases',
            'tax_type' => $taxTypes,
            'amount_class' => $row['amount_class'] ?? null,
            'invoice_class' => $row['invoice_class'] ?? null,
            'rule_period' => $row['rule_period'] ?? null,
            'deduction_reason' => $row['deduction_reason'] ?? null,
        ], fn ($value): bool => $value !== null);
    };
@endphp

<x-ui.page
    :title="__('consumption_tax_summary.title')"
    :description="__('consumption_tax_summary.description')"
>
    @if ($fiscalYear === null || $summary === null)
        <x-ui.card>
            <x-ui.card-body>
                <p class="text-content-muted">{{ __('consumption_tax_summary.no_summary') }}</p>
            </x-ui.card-body>
        </x-ui.card>
    @else
        <div class="space-y-3">
            @if ($applicabilityStatus === 'simulation_exempt')
                <x-ui.alert variant="warning">
                    {{ __('consumption_tax_summary.status.simulation_exempt') }}
                </x-ui.alert>
            @elseif ($paymentGeneral && $paymentGeneral['status'] === 'reference_only')
                <x-ui.alert variant="warning">
                    {{ __('consumption_tax_summary.status.reference_only') }}
                </x-ui.alert>
            @endif

            @if (! empty($assumptionNotes))
                <x-ui.alert variant="info">
                    <ul class="list-disc space-y-1 pl-5">
                        @foreach ($assumptionNotes as $note)
                            <li>{{ __('consumption_tax_summary.assumption_notes.'.$note) }}</li>
                        @endforeach
                    </ul>
                </x-ui.alert>
            @endif
        </div>

        {{-- =================================================== --}}
        {{-- Section 1: 申告書に転記する数字 --}}
        {{-- =================================================== --}}
        <section class="space-y-4">
            <div class="space-y-1">
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-content-muted">Section 1</p>
                <h2 class="text-xl font-bold tracking-tight text-content">
                    {{ __('consumption_tax_summary.sections.declare') }}
                </h2>
                <p class="text-sm text-content-muted">{{ __('consumption_tax_summary.sections.declare_lede') }}</p>
            </div>

            <div class="flex flex-wrap items-start gap-4">
            {{-- 1-1 納付税額 --}}
            @if ($paymentGeneral)
                <x-ui.card variant="revenue">
                    <x-ui.card-header variant="revenue">
                        <div class="flex flex-col gap-1">
                            <span>1-1. {{ __('consumption_tax_summary.payment.heading') }}</span>
                            <span class="text-xs font-normal text-content-muted">{{ __('consumption_tax_summary.payment.note') }}</span>
                        </div>
                    </x-ui.card-header>
                    <x-ui.table>
                            <thead class="bg-surface-muted">
                                <tr>
                                    <x-ui.table.th class="w-32">{{ __('consumption_tax_summary.payment.columns.category') }}</x-ui.table.th>
                                    <x-ui.table.th>{{ __('consumption_tax_summary.payment.columns.detail') }}</x-ui.table.th>
                                    <x-ui.table.th align="right" class="w-48">{{ __('consumption_tax_summary.payment.columns.amount') }}</x-ui.table.th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $salesNat = (int) $paymentGeneral['national_tax']['sales_tax_amount'];
                                    $inputNat = (int) $paymentGeneral['national_tax']['input_tax_amount'];
                                    $rawNationalDiff = $salesNat - $inputNat;
                                    $nationalPayable = (int) $paymentGeneral['national_tax']['payable'];
                                    $nationalRefund = (int) $paymentGeneral['national_tax']['refund'];
                                    $rawLocalPayable = $nationalPayable > 0 ? intdiv($nationalPayable * 22, 78) : 0;
                                    $rawLocalRefund = $nationalRefund > 0 ? intdiv($nationalRefund * 22, 78) : 0;
                                    $salesTaxTotal = (int) ($salesTaxCalculation['total']['sales_tax_amount'] ?? 0);
                                    $inputTaxTotal = (int) ($inputTaxDeduction['total']['tax_amount'] ?? 0);
                                @endphp
                                <tr>
                                    <x-ui.table.td rowspan="3" class="align-top font-semibold text-content">
                                        {{ __('consumption_tax_summary.payment.national_tax') }}
                                        <span class="mt-1 block text-xs font-normal text-content-muted">{{ __('consumption_tax_summary.payment.national_tax_sub') }}</span>
                                    </x-ui.table.td>
                                    <x-ui.table.td>
                                        <div>{{ __('consumption_tax_summary.payment.rows.sales_tax_national') }}</div>
                                        <div class="mt-1 text-xs font-normal text-content-muted tabular-nums">
                                            @foreach ($paymentFormulaLines('sales_tax_national', ['sales' => number_format($salesTaxTotal), 'raw' => number_format($salesNat)]) as $line)
                                                <div>{{ $line }}</div>
                                            @endforeach
                                        </div>
                                    </x-ui.table.td>
                                    <x-ui.table.td align="right" class="align-top tabular-nums">{{ number_format($salesNat) }}</x-ui.table.td>
                                </tr>
                                <tr>
                                    <x-ui.table.td>
                                        <div>{{ __('consumption_tax_summary.payment.rows.input_tax_deduction') }}</div>
                                        <div class="mt-1 text-xs font-normal text-content-muted tabular-nums">
                                            @foreach ($paymentFormulaLines('input_tax_deduction', ['input' => number_format($inputTaxTotal), 'raw' => number_format($inputNat)]) as $line)
                                                <div>{{ $line }}</div>
                                            @endforeach
                                        </div>
                                    </x-ui.table.td>
                                    <x-ui.table.td align="right" class="align-top tabular-nums">△ {{ number_format($inputNat) }}</x-ui.table.td>
                                </tr>
                                <tr class="bg-accent-revenue/40">
                                    @if ($nationalRefund > 0)
                                        <x-ui.table.td class="font-semibold text-content">
                                            <div>{{ __('consumption_tax_summary.payment.rows.national_tax_refund') }}</div>
                                            <div class="mt-1 text-xs font-normal text-content-muted tabular-nums">
                                                @foreach ($paymentFormulaLines('national_tax_refund', ['sales' => number_format($salesNat), 'input' => number_format($inputNat), 'raw' => number_format(abs($rawNationalDiff))]) as $line)
                                                    <div>{{ $line }}</div>
                                                @endforeach
                                            </div>
                                        </x-ui.table.td>
                                        <x-ui.table.td align="right" class="align-top tabular-nums text-base font-bold text-accent-revenue-fg">△ {{ number_format($nationalRefund) }}</x-ui.table.td>
                                    @else
                                        <x-ui.table.td class="font-semibold text-content">
                                            <div>{{ __('consumption_tax_summary.payment.rows.national_tax_payable') }}</div>
                                            <div class="mt-1 text-xs font-normal text-content-muted tabular-nums">
                                                @foreach ($paymentFormulaLines('national_tax_payable', ['sales' => number_format($salesNat), 'input' => number_format($inputNat), 'raw' => number_format($rawNationalDiff)]) as $line)
                                                    <div>{{ $line }}</div>
                                                @endforeach
                                            </div>
                                        </x-ui.table.td>
                                        <x-ui.table.td align="right" class="align-top tabular-nums text-base font-bold text-accent-revenue-fg">{{ number_format($nationalPayable) }}</x-ui.table.td>
                                    @endif
                                </tr>
                                <tr>
                                    <x-ui.table.td rowspan="2" class="align-top font-semibold text-content">
                                        {{ __('consumption_tax_summary.payment.local_tax') }}
                                        <span class="mt-1 block text-xs font-normal text-content-muted">{{ __('consumption_tax_summary.payment.local_tax_sub') }}</span>
                                    </x-ui.table.td>
                                    <x-ui.table.td>
                                        <div>{{ __('consumption_tax_summary.payment.rows.local_tax_base') }}</div>
                                        <div class="mt-1 text-xs font-normal text-content-muted tabular-nums">
                                            @foreach ($paymentFormulaLines('local_tax_base') as $line)
                                                <div>{{ $line }}</div>
                                            @endforeach
                                        </div>
                                    </x-ui.table.td>
                                    <x-ui.table.td align="right" class="align-top tabular-nums">{{ number_format($nationalPayable) }}</x-ui.table.td>
                                </tr>
                                <tr class="bg-accent-revenue/40">
                                    @if ($paymentGeneral['local_tax']['refund'] > 0)
                                        <x-ui.table.td class="font-semibold text-content">
                                            <div>{{ __('consumption_tax_summary.payment.rows.local_tax_refund') }}</div>
                                            <div class="mt-1 text-xs font-normal text-content-muted tabular-nums">
                                                @foreach ($paymentFormulaLines('local_tax_refund', ['base' => number_format($nationalRefund), 'raw' => number_format($rawLocalRefund)]) as $line)
                                                    <div>{{ $line }}</div>
                                                @endforeach
                                            </div>
                                        </x-ui.table.td>
                                        <x-ui.table.td align="right" class="align-top tabular-nums text-base font-bold text-accent-revenue-fg">△ {{ number_format($paymentGeneral['local_tax']['refund']) }}</x-ui.table.td>
                                    @else
                                        <x-ui.table.td class="font-semibold text-content">
                                            <div>{{ __('consumption_tax_summary.payment.rows.local_tax_payable') }}</div>
                                            <div class="mt-1 text-xs font-normal text-content-muted tabular-nums">
                                                @foreach ($paymentFormulaLines('local_tax_payable', ['base' => number_format($nationalPayable), 'raw' => number_format($rawLocalPayable)]) as $line)
                                                    <div>{{ $line }}</div>
                                                @endforeach
                                            </div>
                                        </x-ui.table.td>
                                        <x-ui.table.td align="right" class="align-top tabular-nums text-base font-bold text-accent-revenue-fg">{{ number_format($paymentGeneral['local_tax']['payable']) }}</x-ui.table.td>
                                    @endif
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="bg-accent-revenue/60">
                                    @if ($paymentGeneral['total_refund'] > 0)
                                        <x-ui.table.td colspan="2" class="font-bold text-content">
                                            <div>{{ __('consumption_tax_summary.payment.total_refund') }}</div>
                                            <div class="mt-1 text-xs font-normal text-content-muted tabular-nums">
                                                @foreach ($paymentFormulaLines('total_refund', ['national' => number_format($nationalRefund), 'local' => number_format($paymentGeneral['local_tax']['refund'])]) as $line)
                                                    <div>{{ $line }}</div>
                                                @endforeach
                                            </div>
                                        </x-ui.table.td>
                                        <x-ui.table.td align="right" class="align-top text-lg font-bold tabular-nums text-accent-revenue-fg">△ {{ number_format($paymentGeneral['total_refund']) }}</x-ui.table.td>
                                    @else
                                        <x-ui.table.td colspan="2" class="font-bold text-content">
                                            <div>{{ __('consumption_tax_summary.payment.total_payable') }}</div>
                                            <div class="mt-1 text-xs font-normal text-content-muted tabular-nums">
                                                @foreach ($paymentFormulaLines('total_payable', ['national' => number_format($nationalPayable), 'local' => number_format($paymentGeneral['local_tax']['payable'])]) as $line)
                                                    <div>{{ $line }}</div>
                                                @endforeach
                                            </div>
                                        </x-ui.table.td>
                                        <x-ui.table.td align="right" class="align-top text-lg font-bold tabular-nums text-accent-revenue-fg">{{ number_format($paymentGeneral['total_payable']) }}</x-ui.table.td>
                                    @endif
                                </tr>
                            </tfoot>
                        </x-ui.table>
                </x-ui.card>
            @endif

            {{-- 1-2 売上税額 --}}
            @if ($salesTaxCalculation && ! empty($salesTaxCalculation['rates']))
                <x-ui.card variant="revenue">
                    <x-ui.card-header variant="revenue">
                        <div class="flex flex-col gap-1">
                            <span>1-2. {{ __('consumption_tax_summary.sales_tax.heading') }}</span>
                            <span class="text-xs font-normal text-content-muted">{{ __('consumption_tax_summary.sales_tax.note') }}</span>
                        </div>
                    </x-ui.card-header>
                    <x-ui.table>
                            <thead class="bg-surface-muted">
                                <tr>
                                    <x-ui.table.th rowspan="2" class="w-24">{{ __('consumption_tax_summary.sales_tax.columns.rate') }}</x-ui.table.th>
                                    <x-ui.table.th align="right">{{ __('consumption_tax_summary.sales_tax.columns.gross') }}</x-ui.table.th>
                                    <x-ui.table.th align="right">
                                        {{ __('consumption_tax_summary.sales_tax.columns.taxable_transfer') }}
                                        <span class="block text-[10px] font-normal text-content-muted">{{ __('consumption_tax_summary.sales_tax.columns.taxable_transfer_sub') }}</span>
                                    </x-ui.table.th>
                                    <x-ui.table.th align="right">
                                        {{ __('consumption_tax_summary.sales_tax.columns.tax_base') }}
                                        <span class="block text-[10px] font-normal text-content-muted">{{ __('consumption_tax_summary.sales_tax.columns.tax_base_sub') }}</span>
                                    </x-ui.table.th>
                                    <x-ui.table.th align="right" class="w-40">
                                        {{ __('consumption_tax_summary.sales_tax.columns.sales_tax') }}
                                        <span class="block text-[10px] font-normal text-content-muted">{{ __('consumption_tax_summary.sales_tax.columns.sales_tax_sub') }}</span>
                                    </x-ui.table.th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($salesTaxCalculation['rates'] as $rate)
                                    <tr>
                                        <x-ui.table.td class="font-semibold text-content">{{ $rate['label'] }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="tabular-nums">{{ number_format($rate['gross_amount']) }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="tabular-nums text-content-muted">{{ number_format($rate['taxable_transfer_amount']) }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="tabular-nums">{{ number_format($rate['tax_base_amount']) }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="tabular-nums text-base font-bold text-accent-revenue-fg">{{ number_format($rate['sales_tax_amount']) }}</x-ui.table.td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="bg-accent-revenue/60">
                                    <x-ui.table.td class="font-bold text-content">{{ __('consumption_tax_summary.sales_tax.total') }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($salesTaxCalculation['total']['gross_amount']) }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="tabular-nums text-content-muted">—</x-ui.table.td>
                                    <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($salesTaxCalculation['total']['tax_base_amount']) }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="text-lg font-bold tabular-nums text-accent-revenue-fg">{{ number_format($salesTaxCalculation['total']['sales_tax_amount']) }}</x-ui.table.td>
                                </tr>
                            </tfoot>
                        </x-ui.table>
                </x-ui.card>
            @endif

            {{-- 1-3 仕入税額控除 --}}
            @if ($inputTaxDeduction)
                <x-ui.card variant="revenue">
                    <x-ui.card-header variant="revenue">
                        <div class="flex flex-col gap-1">
                            <span>1-3. {{ __('consumption_tax_summary.input_tax.heading') }}</span>
                            <span class="text-xs font-normal text-content-muted">{{ __('consumption_tax_summary.input_tax.note') }}</span>
                        </div>
                    </x-ui.card-header>
                    <x-ui.table>
                            <thead class="bg-surface-muted">
                                <tr>
                                    <x-ui.table.th>{{ __('consumption_tax_summary.input_tax.columns.category') }}</x-ui.table.th>
                                    <x-ui.table.th align="right">{{ __('consumption_tax_summary.input_tax.columns.gross') }}</x-ui.table.th>
                                    <x-ui.table.th align="right" class="w-40">{{ __('consumption_tax_summary.input_tax.columns.tax') }}</x-ui.table.th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <x-ui.table.td>{{ __('consumption_tax_summary.input_tax.rows.standard_rate') }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="tabular-nums">{{ number_format($inputTaxDeduction['standard_rate']['gross_amount']) }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="tabular-nums">{{ number_format($inputTaxDeduction['standard_rate']['tax_amount']) }}</x-ui.table.td>
                                </tr>
                                <tr>
                                    <x-ui.table.td>{{ __('consumption_tax_summary.input_tax.rows.reduced_rate') }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="tabular-nums">{{ number_format($inputTaxDeduction['reduced_rate']['gross_amount']) }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="tabular-nums">{{ number_format($inputTaxDeduction['reduced_rate']['tax_amount']) }}</x-ui.table.td>
                                </tr>
                                @if ($inputTaxDeduction['transitional_purchase_amount'] > 0 || $inputTaxDeduction['transitional_deemed_tax_amount'] > 0)
                                    <tr>
                                        <x-ui.table.td>{{ __('consumption_tax_summary.input_tax.rows.transitional') }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="tabular-nums">{{ number_format($inputTaxDeduction['transitional_purchase_amount']) }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="tabular-nums">{{ number_format($inputTaxDeduction['transitional_deemed_tax_amount']) }}</x-ui.table.td>
                                    </tr>
                                @endif
                            </tbody>
                            <tfoot>
                                <tr class="bg-accent-revenue/60">
                                    <x-ui.table.td class="font-bold text-content">{{ __('consumption_tax_summary.input_tax.total') }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($inputTaxDeduction['total']['gross_amount']) }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="text-lg font-bold tabular-nums text-accent-revenue-fg">{{ number_format($inputTaxDeduction['total']['tax_amount']) }}</x-ui.table.td>
                                </tr>
                            </tfoot>
                        </x-ui.table>
                </x-ui.card>
            @endif
            </div>
        </section>

        {{-- =================================================== --}}
        {{-- Section 2: 内訳 --}}
        {{-- =================================================== --}}
        <section class="space-y-4">
            <div class="space-y-1">
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-content-muted">Section 2</p>
                <h2 class="text-xl font-bold tracking-tight text-content">
                    {{ __('consumption_tax_summary.sections.breakdown') }}
                </h2>
                <p class="text-sm text-content-muted">{{ __('consumption_tax_summary.sections.breakdown_lede') }}</p>
            </div>

            {{-- 2-1 売上内訳 --}}
            @if ($salesSummary)
                <div class="flex flex-wrap items-start gap-4">
                    <x-ui.card>
                        <x-ui.card-header>2-1. {{ __('consumption_tax_summary.sales_breakdown.heading') }}</x-ui.card-header>
                        <x-ui.table>
                                <thead class="bg-surface-muted">
                                    <tr>
                                        <x-ui.table.th>{{ __('consumption_tax_summary.sales_breakdown.columns.category') }}</x-ui.table.th>
                                        <x-ui.table.th align="right">{{ __('consumption_tax_summary.sales_breakdown.columns.gross') }}</x-ui.table.th>
                                        <x-ui.table.th align="right" class="w-40">{{ __('consumption_tax_summary.sales_breakdown.columns.tax') }}</x-ui.table.th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach (['standard_rate', 'reduced_rate', 'tax_exempt', 'non_taxable', 'out_of_scope'] as $key)
                                        @php $rowDescriptor = $taxBucketDescriptor('sales', $key); @endphp
                                        <tr
                                            @if ($rowDescriptor)
                                                wire:click="openDrilldown({{ \Illuminate\Support\Js::from($rowDescriptor) }})"
                                                class="cursor-pointer hover:bg-surface-muted"
                                            @endif
                                        >
                                            <x-ui.table.td>{{ $salesSummary[$key]['label'] }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="tabular-nums">{{ number_format($salesSummary[$key]['gross_amount']) }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="tabular-nums text-content-muted">
                                                {{ $salesSummary[$key]['tax_amount'] === null ? __('consumption_tax_summary.not_applicable') : number_format($salesSummary[$key]['tax_amount']) }}
                                            </x-ui.table.td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="bg-surface-muted">
                                        <x-ui.table.td class="font-bold">{{ $salesSummary['total']['label'] }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($salesSummary['total']['gross_amount']) }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($salesSummary['total']['tax_amount']) }}</x-ui.table.td>
                                    </tr>
                                </tfoot>
                            </x-ui.table>
                    </x-ui.card>
                </div>
            @endif

            {{-- 2-2 仕入内訳 / 2-3 経費内訳 (content-width card, 内部の2テーブルをfloat) --}}
            <div class="flex flex-wrap items-start gap-4">
            @foreach ([
                ['index' => '2-2', 'heading_key' => 'purchase_heading', 'matrix' => $purchaseMatrix],
                ['index' => '2-3', 'heading_key' => 'expense_heading', 'matrix' => $expenseMatrix],
            ] as $group)
                @php
                    $matrix = $group['matrix'];
                    $rowsByAmountClass = $matrixByAmountClass($matrix);
                @endphp
                @if ($matrix)
                    <x-ui.card>
                        <x-ui.card-header>
                            <div class="flex flex-col gap-1">
                                <span>{{ $group['index'] }}. {{ __('consumption_tax_summary.input_breakdown.'.$group['heading_key']) }}</span>
                                <span class="text-xs font-normal text-content-muted">{{ __('consumption_tax_summary.input_breakdown.note') }}</span>
                            </div>
                        </x-ui.card-header>
                        <div class="flex flex-wrap items-start divide-x divide-line">
                            {{-- 税区分別サマリ --}}
                            <x-ui.table>
                                <thead class="bg-surface-muted">
                                    <tr>
                                        <x-ui.table.th>{{ __('consumption_tax_summary.input_breakdown.summary_columns.category') }}</x-ui.table.th>
                                        <x-ui.table.th align="right">{{ __('consumption_tax_summary.input_breakdown.summary_columns.gross') }}</x-ui.table.th>
                                        <x-ui.table.th align="right" class="w-40">{{ __('consumption_tax_summary.input_breakdown.summary_columns.tax') }}</x-ui.table.th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach (['standard_rate', 'reduced_rate', 'tax_exempt', 'non_taxable', 'out_of_scope'] as $key)
                                        @php
                                            $rowDescriptor = $group['index'] === '2-2'
                                                ? $taxBucketDescriptor('purchases', $key)
                                                : null;
                                        @endphp
                                        <tr
                                            @if ($rowDescriptor)
                                                wire:click="openDrilldown({{ \Illuminate\Support\Js::from($rowDescriptor) }})"
                                                class="cursor-pointer hover:bg-surface-muted"
                                            @endif
                                        >
                                            <x-ui.table.td>{{ $matrix[$key]['label'] }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="tabular-nums">{{ number_format($matrix[$key]['gross_amount']) }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="tabular-nums text-content-muted">
                                                {{ $matrix[$key]['tax_amount'] === null ? __('consumption_tax_summary.not_applicable') : number_format($matrix[$key]['tax_amount']) }}
                                            </x-ui.table.td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="bg-surface-muted">
                                        <x-ui.table.td class="font-bold">{{ $matrix['total']['label'] }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($matrix['total']['gross_amount']) }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($matrix['total']['tax_amount']) }}</x-ui.table.td>
                                    </tr>
                                </tfoot>
                            </x-ui.table>

                            {{-- マトリクス（金額区分×インボイス区分×適用期間×税率） --}}
                            @if ($rowsByAmountClass->isNotEmpty())
                                @php $matrixTotals = $matrixTaxableTotals($matrix); @endphp
                                <x-ui.table>
                                    <thead class="bg-surface-muted">
                                        <tr>
                                            <x-ui.table.th>{{ __('consumption_tax_summary.input_breakdown.matrix_columns.amount_class') }}</x-ui.table.th>
                                            <x-ui.table.th>{{ __('consumption_tax_summary.input_breakdown.matrix_columns.invoice_class') }}</x-ui.table.th>
                                            <x-ui.table.th align="right" class="w-16">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.rate') }}</x-ui.table.th>
                                            <x-ui.table.th align="right">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.gross') }}</x-ui.table.th>
                                            <x-ui.table.th align="right">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.tax') }}</x-ui.table.th>
                                            <x-ui.table.th align="right" class="w-32">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.tax_used') }}</x-ui.table.th>
                                            <x-ui.table.th align="right" class="w-20">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.deduction_rate') }}</x-ui.table.th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($rowsByAmountClass as $amountClass => $groupRows)
                                            @php
                                                $groupSubRowCount = $countGroupSubRows($groupRows);
                                                $isFirstInAmountClass = true;
                                            @endphp
                                            @foreach ($groupRows as $row)
                                                @php
                                                    $rateRows = $expandRateRows($row);
                                                    $isNonQualified = ($row['invoice_class'] ?? null) === 'without_invoice';
                                                @endphp
                                                @foreach ($rateRows as $rateRow)
                                                    @php
                                                        $rowDescriptor = $group['index'] === '2-2'
                                                            ? $purchaseMatrixRowDescriptor($row, $rateRow)
                                                            : null;
                                                    @endphp
                                                    <tr
                                                        @class([
                                                            'bg-status-warning/20' => $isNonQualified,
                                                            'cursor-pointer hover:bg-surface-muted' => $rowDescriptor,
                                                        ])
                                                        @if ($rowDescriptor)
                                                            wire:click="openDrilldown({{ \Illuminate\Support\Js::from($rowDescriptor) }})"
                                                        @endif
                                                    >
                                                        @if ($isFirstInAmountClass)
                                                            <x-ui.table.td rowspan="{{ $groupSubRowCount }}" class="align-top font-semibold text-content">
                                                                {{ __('consumption_tax_summary.amount_class.'.$amountClass) }}
                                                                @if ($amountClass === 'below_ten_thousand_yen')
                                                                    <span class="mt-1 block text-xs font-normal text-content-muted">{{ __('consumption_tax_summary.amount_class.below_ten_thousand_yen_sub') }}</span>
                                                                @endif
                                                            </x-ui.table.td>
                                                            @php $isFirstInAmountClass = false; @endphp
                                                        @endif
                                                        @if ($loop->first)
                                                            @php $periodLabel = $rulePeriodLabel($row); @endphp
                                                            <x-ui.table.td rowspan="{{ count($rateRows) }}" class="align-top">
                                                                <div>{{ $row['invoice_class_label'] }}</div>
                                                                @if ($periodLabel !== '—')
                                                                    <div class="mt-1 text-xs font-normal text-content-muted">{{ $periodLabel }}</div>
                                                                @endif
                                                            </x-ui.table.td>
                                                        @endif
                                                        <x-ui.table.td align="right" class="font-semibold text-content">{{ $rateRow['label'] }}</x-ui.table.td>
                                                        <x-ui.table.td align="right" class="tabular-nums">{{ number_format($rateRow['gross']) }}</x-ui.table.td>
                                                        <x-ui.table.td align="right" class="tabular-nums">{{ number_format($rateRow['tax']) }}</x-ui.table.td>
                                                        <x-ui.table.td align="right" class="tabular-nums font-semibold">{{ number_format((int) $rateRow['tax_used']) }}</x-ui.table.td>
                                                        @if ($loop->first)
                                                            <x-ui.table.td rowspan="{{ count($rateRows) }}" align="right" class="align-top tabular-nums text-content-muted">
                                                                {{ $deductionRateLabel($row['deduction_rate']) }}
                                                            </x-ui.table.td>
                                                        @endif
                                                    </tr>
                                                @endforeach
                                            @endforeach
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr class="bg-surface-muted">
                                            <x-ui.table.td colspan="3" class="font-bold">{{ __('consumption_tax_summary.input_breakdown.total') }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($matrixTotals['gross']) }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($matrixTotals['tax']) }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($matrixTotals['tax_used']) }}</x-ui.table.td>
                                            <x-ui.table.td></x-ui.table.td>
                                        </tr>
                                    </tfoot>
                                </x-ui.table>
                            @endif
                        </div>
                    </x-ui.card>
                @endif
            @endforeach
            </div>

            {{-- 2-4 固定資産内訳 (content-width card) --}}
            @if ($fixedAssetMatrix)
                @php
                    $fixedAssetRows = $matrixByAmountClass($fixedAssetMatrix);
                @endphp
                <div class="flex flex-wrap items-start gap-4">
                    <x-ui.card>
                        <x-ui.card-header>
                            <div class="flex flex-col gap-1">
                                <span>2-4. {{ __('consumption_tax_summary.input_breakdown.fixed_asset_heading') }}</span>
                                <span class="text-xs font-normal text-content-muted">{{ __('consumption_tax_summary.input_breakdown.note') }}</span>
                            </div>
                        </x-ui.card-header>
                        {{-- 税区分別サマリ --}}
                        <x-ui.table>
                            <thead class="bg-surface-muted">
                                <tr>
                                    <x-ui.table.th>{{ __('consumption_tax_summary.input_breakdown.summary_columns.category') }}</x-ui.table.th>
                                    <x-ui.table.th align="right">{{ __('consumption_tax_summary.input_breakdown.summary_columns.gross') }}</x-ui.table.th>
                                    <x-ui.table.th align="right" class="w-40">{{ __('consumption_tax_summary.input_breakdown.summary_columns.tax') }}</x-ui.table.th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (['standard_rate', 'reduced_rate', 'tax_exempt', 'non_taxable', 'out_of_scope'] as $key)
                                    <tr>
                                        <x-ui.table.td>{{ $fixedAssetMatrix[$key]['label'] }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="tabular-nums">{{ number_format($fixedAssetMatrix[$key]['gross_amount']) }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="tabular-nums text-content-muted">
                                            {{ $fixedAssetMatrix[$key]['tax_amount'] === null ? __('consumption_tax_summary.not_applicable') : number_format($fixedAssetMatrix[$key]['tax_amount']) }}
                                        </x-ui.table.td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="bg-surface-muted">
                                    <x-ui.table.td class="font-bold">{{ $fixedAssetMatrix['total']['label'] }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($fixedAssetMatrix['total']['gross_amount']) }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($fixedAssetMatrix['total']['tax_amount']) }}</x-ui.table.td>
                                </tr>
                            </tfoot>
                        </x-ui.table>

                        {{-- マトリクス（金額区分×インボイス区分×適用期間×税率） --}}
                        @if ($fixedAssetRows->isNotEmpty())
                            @php $fixedAssetTotals = $matrixTaxableTotals($fixedAssetMatrix); @endphp
                            <x-ui.table class="border-t border-line">
                                <thead class="bg-surface-muted">
                                    <tr>
                                        <x-ui.table.th>{{ __('consumption_tax_summary.input_breakdown.matrix_columns.amount_class') }}</x-ui.table.th>
                                        <x-ui.table.th>{{ __('consumption_tax_summary.input_breakdown.matrix_columns.invoice_class') }}</x-ui.table.th>
                                        <x-ui.table.th>{{ __('consumption_tax_summary.input_breakdown.matrix_columns.rule_period') }}</x-ui.table.th>
                                        <x-ui.table.th align="right" class="w-16">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.rate') }}</x-ui.table.th>
                                        <x-ui.table.th align="right">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.gross') }}</x-ui.table.th>
                                        <x-ui.table.th align="right">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.tax') }}</x-ui.table.th>
                                        <x-ui.table.th align="right" class="w-32">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.tax_used') }}</x-ui.table.th>
                                        <x-ui.table.th align="right" class="w-20">{{ __('consumption_tax_summary.input_breakdown.matrix_columns.deduction_rate') }}</x-ui.table.th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($fixedAssetRows as $amountClass => $groupRows)
                                        @php
                                            $groupSubRowCount = $countGroupSubRows($groupRows);
                                            $isFirstInAmountClass = true;
                                        @endphp
                                        @foreach ($groupRows as $row)
                                            @php
                                                $rateRows = $expandRateRows($row);
                                                $isNonQualified = ($row['invoice_class'] ?? null) === 'without_invoice';
                                            @endphp
                                            @foreach ($rateRows as $rateRow)
                                                <tr @class(['bg-status-warning/20' => $isNonQualified])>
                                                    @if ($isFirstInAmountClass)
                                                        <x-ui.table.td rowspan="{{ $groupSubRowCount }}" class="align-top font-semibold text-content">
                                                            {{ __('consumption_tax_summary.amount_class.'.$amountClass) }}
                                                            @if ($amountClass === 'below_ten_thousand_yen')
                                                                <span class="mt-1 block text-xs font-normal text-content-muted">{{ __('consumption_tax_summary.amount_class.below_ten_thousand_yen_sub') }}</span>
                                                            @endif
                                                        </x-ui.table.td>
                                                        @php $isFirstInAmountClass = false; @endphp
                                                    @endif
                                                    @if ($loop->first)
                                                        <x-ui.table.td rowspan="{{ count($rateRows) }}" class="align-top">
                                                            {{ $row['invoice_class_label'] }}
                                                        </x-ui.table.td>
                                                        <x-ui.table.td rowspan="{{ count($rateRows) }}" class="align-top text-content-muted">
                                                            {{ $rulePeriodLabel($row) }}
                                                        </x-ui.table.td>
                                                    @endif
                                                    <x-ui.table.td align="right" class="font-semibold text-content">{{ $rateRow['label'] }}</x-ui.table.td>
                                                    <x-ui.table.td align="right" class="tabular-nums">{{ number_format($rateRow['gross']) }}</x-ui.table.td>
                                                    <x-ui.table.td align="right" class="tabular-nums">{{ number_format($rateRow['tax']) }}</x-ui.table.td>
                                                    <x-ui.table.td align="right" class="tabular-nums font-semibold">{{ number_format((int) $rateRow['tax_used']) }}</x-ui.table.td>
                                                    @if ($loop->first)
                                                        <x-ui.table.td rowspan="{{ count($rateRows) }}" align="right" class="align-top tabular-nums text-content-muted">
                                                            {{ $deductionRateLabel($row['deduction_rate']) }}
                                                        </x-ui.table.td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                        @endforeach
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="bg-surface-muted">
                                        <x-ui.table.td colspan="4" class="font-bold">{{ __('consumption_tax_summary.input_breakdown.total') }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($fixedAssetTotals['gross']) }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($fixedAssetTotals['tax']) }}</x-ui.table.td>
                                        <x-ui.table.td align="right" class="font-bold tabular-nums">{{ number_format($fixedAssetTotals['tax_used']) }}</x-ui.table.td>
                                        <x-ui.table.td></x-ui.table.td>
                                    </tr>
                                </tfoot>
                            </x-ui.table>
                        @endif
                    </x-ui.card>
                </div>
            @endif
        </section>
    @endif

    <x-ui.dialog :show="$drilldown !== null" close-action="closeDrilldown" max-width="fit">
        @if ($drilldown !== null)
            <x-ui.dialog.header>
                <div class="flex items-start justify-between gap-4">
                    <h2 class="text-lg font-semibold text-content">{{ $drilldown['title'] }}</h2>
                    <button type="button" wire:click="closeDrilldown" class="text-sm text-content-muted hover:text-content">
                        {{ __('consumption_tax_summary.drilldown.close') }}
                    </button>
                </div>
            </x-ui.dialog.header>

            <x-ui.dialog.body class="max-h-[70vh] overflow-y-auto p-0">
                @if (empty($drilldown['rows']))
                    <p class="px-6 py-8 text-center text-sm text-content-muted">
                        {{ __('consumption_tax_summary.drilldown.empty') }}
                    </p>
                @else
                    <x-ui.table>
                        <thead class="bg-surface-muted">
                            <tr>
                                <x-ui.table.th class="w-28">{{ __('consumption_tax_summary.drilldown.columns.date') }}</x-ui.table.th>
                                <x-ui.table.th>{{ __('consumption_tax_summary.drilldown.columns.description') }}</x-ui.table.th>
                                <x-ui.table.th>{{ __('consumption_tax_summary.drilldown.columns.counterparty') }}</x-ui.table.th>
                                <x-ui.table.th>{{ __('consumption_tax_summary.drilldown.columns.account') }}</x-ui.table.th>
                                <x-ui.table.th>{{ __('consumption_tax_summary.drilldown.columns.tax_type') }}</x-ui.table.th>
                                <x-ui.table.th align="right">{{ __('consumption_tax_summary.drilldown.columns.gross') }}</x-ui.table.th>
                                <x-ui.table.th align="right">{{ __('consumption_tax_summary.drilldown.columns.tax') }}</x-ui.table.th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($drilldown['rows'] as $row)
                                <tr>
                                    <x-ui.table.td class="tabular-nums whitespace-nowrap">{{ $row['date'] }}</x-ui.table.td>
                                    <x-ui.table.td>{{ $row['description'] }}</x-ui.table.td>
                                    <x-ui.table.td>{{ $row['counterparty_name'] ?? '—' }}</x-ui.table.td>
                                    <x-ui.table.td>{{ $row['account_name'] }}</x-ui.table.td>
                                    <x-ui.table.td class="text-xs text-content-muted">
                                        {{ __('transactions.journal_form.tax_type_labels.'.$row['tax_type']) }}
                                    </x-ui.table.td>
                                    <x-ui.table.td align="right" class="tabular-nums">{{ $formatSignedAmount((int) $row['signed_gross_amount']) }}</x-ui.table.td>
                                    <x-ui.table.td align="right" class="tabular-nums text-content-muted">{{ $formatSignedAmount((int) $row['signed_tax_amount']) }}</x-ui.table.td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="bg-surface-muted">
                                <x-ui.table.td colspan="5" class="font-bold">{{ __('consumption_tax_summary.drilldown.total') }}</x-ui.table.td>
                                <x-ui.table.td align="right" class="font-bold tabular-nums">{{ $formatSignedAmount($drilldown['totals']['gross']) }}</x-ui.table.td>
                                <x-ui.table.td align="right" class="font-bold tabular-nums">{{ $formatSignedAmount($drilldown['totals']['tax']) }}</x-ui.table.td>
                            </tr>
                        </tfoot>
                    </x-ui.table>
                @endif
            </x-ui.dialog.body>
        @endif
    </x-ui.dialog>
</x-ui.page>
