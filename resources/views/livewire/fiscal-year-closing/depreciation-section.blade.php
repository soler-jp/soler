<div>
    <x-ui.card>
        <x-ui.card-header>
            {{ __('fiscal_year_closing.depreciation.section_title') }}
        </x-ui.card-header>

        <div class="space-y-4 px-4 py-4">
            @if ($noticeMessage)
                <p class="border border-status-success-border bg-status-success px-4 py-3 text-sm text-status-success-fg rounded-card">
                    {{ $noticeMessage }}
                </p>
            @endif

            @if ($errorMessage)
                <p class="border border-status-danger-border bg-status-danger px-4 py-3 text-sm text-status-danger-fg rounded-card">
                    {{ $errorMessage }}
                </p>
            @endif

            @if ($items === [])
                <p class="text-sm text-content-muted">
                    {{ __('fiscal_year_closing.depreciation.no_assets') }}
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-line text-left text-content-muted">
                            <tr>
                                <th class="py-2 pr-3 font-medium">{{ __('fiscal_year_closing.depreciation.columns.name') }}</th>
                                <th class="py-2 pr-3 font-medium text-right">{{ __('fiscal_year_closing.depreciation.columns.total_amount') }}</th>
                                <th class="py-2 pr-3 font-medium text-right">{{ __('fiscal_year_closing.depreciation.columns.percent') }}</th>
                                <th class="py-2 pr-3 font-medium text-right">{{ __('fiscal_year_closing.depreciation.columns.deductible_preview') }}</th>
                                <th class="py-2 pr-3 font-medium text-right"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($items as $item)
                                @php $previewAmount = $this->deductiblePreviewAmount($item['entry_id']); @endphp
                                <tr wire:key="depreciation-entry-{{ $item['entry_id'] }}" class="align-top">
                                    <td class="py-3 pr-3">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold text-content">{{ $item['name'] }}</span>
                                            @if ($item['is_manually_adjusted'])
                                                <span class="text-xs px-2 py-0.5 rounded-control bg-status-warning text-status-warning-fg border border-status-warning-border">
                                                    {{ __('fiscal_year_closing.depreciation.manually_adjusted_badge') }}
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="py-3 pr-3 text-right tabular-nums text-content">
                                        {{ number_format($item['total_amount']) }} {{ __('fiscal_year_closing.depreciation.yen_unit') }}
                                    </td>
                                    <td class="py-3 pr-3 text-right">
                                        @if ($item['is_posted'])
                                            <span class="tabular-nums text-content-muted">{{ (int) round($item['business_usage_ratio'] * 100) }}{{ __('fiscal_year_closing.depreciation.percent_unit') }}</span>
                                        @else
                                            <div class="inline-flex items-center gap-2">
                                                <x-ui.input
                                                    type="text"
                                                    inputmode="numeric"
                                                    class="!w-14 px-1.5 text-right"
                                                    wire:model.live="businessUsagePercents.{{ $item['entry_id'] }}"
                                                />
                                                <span class="text-sm text-content-muted">
                                                    {{ __('fiscal_year_closing.depreciation.percent_unit') }}
                                                </span>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-3 text-right tabular-nums text-content">
                                        @if ($item['is_posted'])
                                            {{ number_format($item['deductible_amount']) }} {{ __('fiscal_year_closing.depreciation.yen_unit') }}
                                        @else
                                            {{ $previewAmount !== null ? number_format($previewAmount).' '.__('fiscal_year_closing.depreciation.yen_unit') : '-' }}
                                        @endif
                                    </td>
                                    <td class="py-3 pr-3 text-right whitespace-nowrap">
                                        @if ($item['is_posted'])
                                            <span class="inline-flex w-fit rounded-control border border-status-info-border bg-status-info px-2 py-0.5 text-xs text-status-info-fg">
                                                {{ __('fiscal_year_closing.depreciation.already_posted_short') }}
                                            </span>
                                        @else
                                            <form wire:submit="post({{ $item['entry_id'] }})">
                                                <x-ui.button type="submit" variant="primary">
                                                    <span wire:loading.remove wire:target="post({{ $item['entry_id'] }})">
                                                        {{ $previewAmount !== null
                                                            ? __('fiscal_year_closing.depreciation.post_button', ['amount' => $this->japaneseAmountLabel($previewAmount)])
                                                            : __('fiscal_year_closing.depreciation.post_button_fallback') }}
                                                    </span>
                                                    <span wire:loading wire:target="post({{ $item['entry_id'] }})">
                                                        {{ __('fiscal_year_closing.depreciation.posting') }}
                                                    </span>
                                                </x-ui.button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </x-ui.card>
</div>
