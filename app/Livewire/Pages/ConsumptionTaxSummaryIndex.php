<?php

namespace App\Livewire\Pages;

use App\Models\JournalEntry;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ConsumptionTaxSummaryIndex extends Component
{
    private const ALLOWED_SCOPES = ['sales', 'purchases', 'expenses', 'fixed_assets'];

    /**
     * items[] のフィールド名と揃える。descriptor に載っているキーだけで AND フィルタする。
     */
    private const ALLOWED_FILTER_KEYS = [
        'tax_type',
        'amount_class',
        'invoice_class',
        'rule_period',
        'deduction_reason',
    ];

    #[Locked]
    public ?array $drilldownDescriptor = null;

    public function openDrilldown(array $descriptor): void
    {
        $scope = $descriptor['scope'] ?? null;

        if (! in_array($scope, self::ALLOWED_SCOPES, true)) {
            return;
        }

        $normalized = ['scope' => $scope];

        foreach (self::ALLOWED_FILTER_KEYS as $key) {
            if (! array_key_exists($key, $descriptor)) {
                continue;
            }

            $values = $descriptor[$key];
            if (! is_array($values)) {
                $values = [$values];
            }

            if ($values === []) {
                continue;
            }

            // null は集計上の "未指定" バケット（例: out_of_scope が null と一緒に括られる）
            // と対応するため保持する。空文字だけ捨てる。
            $normalized[$key] = array_values(array_map(
                fn ($value): ?string => $value === null ? null : (string) $value,
                array_filter(
                    $values,
                    fn ($value): bool => $value === null || $value !== '',
                ),
            ));
        }

        $this->drilldownDescriptor = $normalized;
    }

    public function closeDrilldown(): void
    {
        $this->drilldownDescriptor = null;
    }

    public function render(): View
    {
        $fiscalYear = auth()->user()?->selectedBusinessUnit?->currentFiscalYear;
        $summary = $fiscalYear?->calculateConsumptionTaxSummary();

        return view('livewire.pages.consumption-tax-summary-index', [
            'fiscalYear' => $fiscalYear,
            'summary' => $summary,
            'drilldown' => $this->buildDrilldown($summary),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $summary
     * @return array{
     *     title: string,
     *     rows: array<int, array<string, mixed>>,
     *     totals: array{gross: int, tax: int}
     * }|null
     */
    private function buildDrilldown(?array $summary): ?array
    {
        if ($this->drilldownDescriptor === null || $summary === null) {
            return null;
        }

        $scope = $this->drilldownDescriptor['scope'];
        $items = collect($summary[$scope]['items'] ?? []);

        foreach (self::ALLOWED_FILTER_KEYS as $key) {
            if (! isset($this->drilldownDescriptor[$key])) {
                continue;
            }

            $allowedValues = $this->drilldownDescriptor[$key];
            $items = $items->filter(function (array $item) use ($key, $allowedValues): bool {
                $value = $item[$key] ?? null;
                if ($value !== null) {
                    $value = (string) $value;
                }

                return in_array($value, $allowedValues, true);
            });
        }

        $items = $items->values()->all();

        return [
            'title' => $this->formatTitle($this->drilldownDescriptor),
            'rows' => $items,
            'totals' => [
                'gross' => (int) collect($items)->sum('signed_gross_amount'),
                'tax' => (int) collect($items)->sum('signed_tax_amount'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $descriptor
     */
    private function formatTitle(array $descriptor): string
    {
        $parts = [__("consumption_tax_summary.drilldown.scope_labels.{$descriptor['scope']}")];

        if (isset($descriptor['tax_type'])) {
            $parts[] = $this->bucketLabelFromTaxTypes($descriptor['tax_type'])
                ?? implode(' / ', array_map(
                    fn (?string $key): string => $key === null
                        ? __('consumption_tax_summary.drilldown.bucket_labels.out_of_scope')
                        : __("transactions.journal_form.tax_type_labels.{$key}"),
                    $descriptor['tax_type'],
                ));
        }

        if (isset($descriptor['amount_class'])) {
            $parts[] = implode(' / ', array_map(
                fn (string $key): string => __("consumption_tax_summary.amount_class.{$key}"),
                $descriptor['amount_class'],
            ));
        }

        if (isset($descriptor['invoice_class'])) {
            $parts[] = implode(' / ', array_map(
                fn (string $key): string => $this->invoiceClassLabel($key, $descriptor['deduction_reason'] ?? null),
                $descriptor['invoice_class'],
            ));
        }

        if (isset($descriptor['rule_period'])) {
            $parts[] = implode(' / ', array_map(
                fn (string $key): string => $this->rulePeriodLabel($key, $descriptor['deduction_reason'] ?? null),
                $descriptor['rule_period'],
            ));
        }

        if (isset($descriptor['deduction_reason'])) {
            $parts[] = implode(' / ', array_map(
                fn (string $key): string => __("consumption_tax_summary.drilldown.deduction_reason_labels.{$key}"),
                $descriptor['deduction_reason'],
            ));
        }

        return __('consumption_tax_summary.drilldown.title', [
            'labels' => implode(' ', array_values(array_unique(array_filter($parts, fn (string $part): bool => $part !== '')))),
        ]);
    }

    /**
     * Calculator 側の「税区分バケット」（10%/8%/免税/非課税/不課税）に対応する tax_type セットは
     * 集約ラベルにまとめる。それ以外は tax_type ラベルの羅列で扱う。
     *
     * @param  array<int, ?string>  $taxTypes
     */
    private function bucketLabelFromTaxTypes(array $taxTypes): ?string
    {
        $signature = $this->signatureForTaxTypes($taxTypes);

        return match ($signature) {
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10.'|'.JournalEntry::TAX_TYPE_TAXABLE_SALES_10 => '10%',
            JournalEntry::TAX_TYPE_TAXABLE_SALES_8 => '8%',
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10.'|'.JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10 => '10%',
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8 => '8%',
            JournalEntry::TAX_TYPE_ZERO_RATED => __('consumption_tax_summary.drilldown.bucket_labels.zero_rated'),
            JournalEntry::TAX_TYPE_EXEMPT => __('consumption_tax_summary.drilldown.bucket_labels.exempt'),
            '|'.JournalEntry::TAX_TYPE_OUT_OF_SCOPE => __('consumption_tax_summary.drilldown.bucket_labels.out_of_scope'),
            default => null,
        };
    }

    /**
     * @param  array<int, ?string>  $taxTypes
     */
    private function signatureForTaxTypes(array $taxTypes): string
    {
        $normalized = array_map(fn (?string $v): string => $v ?? '', $taxTypes);
        sort($normalized);

        return implode('|', $normalized);
    }

    /**
     * @param  array<int, string>|null  $deductionReasons
     */
    private function invoiceClassLabel(string $invoiceClass, ?array $deductionReasons): string
    {
        if ($deductionReasons === ['small_purchase_special']) {
            return '-';
        }

        return __("consumption_tax_summary.drilldown.invoice_class_labels.{$invoiceClass}");
    }

    /**
     * @param  array<int, string>|null  $deductionReasons
     */
    private function rulePeriodLabel(string $rulePeriod, ?array $deductionReasons): string
    {
        if ($deductionReasons === ['small_purchase_special']) {
            return __('consumption_tax_summary.drilldown.deduction_reason_labels.small_purchase_special');
        }

        return __("consumption_tax_summary.drilldown.rule_period_labels.{$rulePeriod}");
    }
}
