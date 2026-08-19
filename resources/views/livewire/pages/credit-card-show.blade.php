<div>
    <div class="space-y-6">
        @if (! $hasAnyStatements)
            <x-ui.card>
                <x-ui.card-body class="space-y-2 py-10 text-center">
                    <h2 class="text-lg font-semibold text-content">{{ __('credit_cards.show.empty_title') }}</h2>
                    <p class="text-sm leading-6 text-content-muted">{{ __('credit_cards.show.empty_description') }}</p>
                </x-ui.card-body>
            </x-ui.card>
        @else
            <div class="space-y-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <x-ui.button variant="secondary" class="w-full sm:w-auto" wire:click="selectPreviousYear" :disabled="! $hasPreviousYear">
                        {{ __('credit_cards.show.year_navigation.previous') }}
                    </x-ui.button>
                    <p class="text-center text-sm font-semibold text-content">
                        {{ $activeYearLabel ?? __('credit_cards.show.year_navigation.unknown') }}
                    </p>
                    <x-ui.button variant="secondary" class="w-full sm:w-auto" wire:click="selectNextYear" :disabled="! $hasNextYear">
                        {{ __('credit_cards.show.year_navigation.next') }}
                    </x-ui.button>
                </div>

                <div class="space-y-0">
                    <div class="overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                        <x-ui.tab-list class="px-0 pt-0">
                            @foreach ($statementTabs as $tab)
                                @if ($tab['is_available'] && $tab['id'] !== null)
                                    <x-ui.tab
                                        :active="$activeStatementId === $tab['id']"
                                        wire:click="selectStatement({{ $tab['id'] }})"
                                    >
                                        {{ $tab['label'] }}
                                    </x-ui.tab>
                                @else
                                    <x-ui.tab
                                        :active="$activeStatementId === $tab['id']"
                                        :disabled="! $tab['is_available']"
                                    >
                                        {{ $tab['label'] }}
                                    </x-ui.tab>
                                @endif
                            @endforeach
                        </x-ui.tab-list>
                    </div>

                    <x-ui.tab-panel>
                        <div class="flex flex-wrap items-center justify-end gap-2 px-3 pt-3">
                            @if ($isTaxable)
                                <button type="button"
                                    wire:click="toggleTaxColumn"
                                    @class([
                                        'inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                        'bg-action-primary text-action-primary-fg border-transparent font-semibold hover:bg-action-primary-hover' => $showTaxColumn,
                                        'bg-surface text-content border-line hover:bg-surface-muted hover:border-content-muted' => ! $showTaxColumn,
                                    ])>
                                    {{ $showTaxColumn ? __('credit_cards.show.toggle.hide_tax') : __('credit_cards.show.toggle.show_tax') }}
                                </button>
                            @endif
                            <button type="button"
                                wire:click="toggleBusinessRatioColumn"
                                @class([
                                    'inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                    'bg-action-primary text-action-primary-fg border-transparent font-semibold hover:bg-action-primary-hover' => $showBusinessRatioColumn,
                                    'bg-surface text-content border-line hover:bg-surface-muted hover:border-content-muted' => ! $showBusinessRatioColumn,
                                ])>
                                {{ $showBusinessRatioColumn ? __('credit_cards.show.toggle.hide_business_ratio') : __('credit_cards.show.toggle.show_business_ratio') }}
                            </button>
                        </div>

                        <div class="overflow-x-auto">
                            @php
                                $taxOptions = collect(\App\Livewire\Pages\CreditCardShow::TAX_OPTIONS)
                                    ->mapWithKeys(fn ($opt) => [$opt => __('credit_cards.show.tax_options.'.$opt)])
                                    ->all();
                                $columnCount = 5
                                    + ($isTaxable && $showTaxColumn ? 1 : 0)
                                    + ($showBusinessRatioColumn ? 1 : 0);
                            @endphp
                            <table class="min-w-full table-auto text-sm">
                                <thead class="border-b border-line bg-surface-muted text-content">
                                    <tr>
                                        <th wire:key="th-used-on" class="w-px whitespace-nowrap px-3 py-3 text-left font-semibold">{{ __('credit_cards.show.table.used_on') }}</th>
                                        <th wire:key="th-description" class="w-px whitespace-nowrap px-3 py-3 text-left font-semibold">{{ __('credit_cards.show.table.description') }}</th>
                                        <th wire:key="th-amount" class="w-px whitespace-nowrap px-3 py-3 text-right font-semibold">{{ __('credit_cards.show.table.amount') }}</th>
                                        @if ($isTaxable && $showTaxColumn)
                                            <th wire:key="th-tax" class="w-px whitespace-nowrap px-3 py-3 text-left font-semibold">{{ __('credit_cards.show.table.tax') }}</th>
                                        @endif
                                        <th wire:key="th-account" class="w-full px-3 py-3 text-left font-semibold">{{ __('credit_cards.show.table.account') }}</th>
                                        @if ($showBusinessRatioColumn)
                                            <th wire:key="th-business-ratio" class="w-px whitespace-nowrap px-3 py-3 text-right font-semibold">{{ __('credit_cards.show.table.business_ratio') }}</th>
                                        @endif
                                        <th wire:key="th-register" class="w-px whitespace-nowrap px-3 py-3 text-center font-semibold">{{ __('credit_cards.show.table.register') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    @forelse ($lines as $line)
                                        @php
                                            $form = $lineForms[$line['id']] ?? [
                                                'debit_sub_account_id' => null,
                                                'memo' => '',
                                                'tax_option' => \App\Livewire\Pages\CreditCardShow::TAX_OPTION_10,
                                                'business_ratio' => 100,
                                            ];
                                            $selectedId = $form['debit_sub_account_id'] ?? null;
                                            $isExpanded = $expandedPickerLineId === $line['id'];
                                            $hasPendingSelection = $line['is_unreviewed'] && $selectedId !== null;
                                        @endphp
                                        <tr wire:key="credit-card-line-{{ $line['key'] }}" class="bg-surface text-content">
                                            <td class="w-px whitespace-nowrap px-3 py-3 align-middle">{{ $line['used_on'] }}</td>
                                            <td class="w-px whitespace-nowrap px-3 py-3 align-middle">{{ $line['description'] }}</td>
                                            <td class="w-px whitespace-nowrap px-3 py-3 text-right font-semibold align-middle">{{ $line['amount'] }}</td>

                                            {{-- 消費税 --}}
                                            @if ($isTaxable && $showTaxColumn)
                                                <td wire:key="td-tax-{{ $line['id'] }}" class="w-px whitespace-nowrap px-3 py-3 align-middle">
                                                    @if ($line['is_unreviewed'])
                                                        <div class="inline-flex rounded-control border border-line overflow-hidden bg-surface">
                                                            @foreach ($taxOptions as $taxKey => $taxLabel)
                                                                @php $isTaxSelected = (string) $form['tax_option'] === (string) $taxKey; @endphp
                                                                <button type="button"
                                                                    wire:click="$set('lineForms.{{ $line['id'] }}.tax_option', '{{ $taxKey }}')"
                                                                    @class([
                                                                        'px-2.5 py-1 text-xs font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1 focus-visible:z-10',
                                                                        'bg-action-primary text-action-primary-fg font-semibold' => $isTaxSelected,
                                                                        'text-content hover:bg-surface-muted' => ! $isTaxSelected,
                                                                        'border-l border-line' => ! $loop->first,
                                                                    ])>
                                                                    {{ $taxLabel }}
                                                                </button>
                                                            @endforeach
                                                        </div>
                                                    @else
                                                        <span class="text-xs text-content-muted">—</span>
                                                    @endif
                                                </td>
                                            @endif

                                            {{-- 勘定科目 / メモ or ステータス --}}
                                            <td class="w-full px-3 py-3 align-top">
                                                @if ($line['is_unreviewed'])
                                                    <div class="space-y-2">
                                                        <div class="flex flex-wrap items-center gap-1.5">
                                                            @foreach ($standardExpenseSubAccounts as $option)
                                                                @php $isSelected = (int) $selectedId === (int) $option['id']; @endphp
                                                                <button type="button"
                                                                    wire:click="selectDebitSubAccount({{ $line['id'] }}, {{ $option['id'] }})"
                                                                    @class([
                                                                        'px-2.5 py-1 text-xs font-medium rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                        'bg-action-primary text-action-primary-fg border-transparent font-semibold ring-2 ring-action-primary/50 shadow-sm hover:bg-action-primary-hover' => $isSelected,
                                                                        'bg-surface text-content border-line hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isSelected,
                                                                    ])>
                                                                    {{ $option['label'] }}
                                                                </button>
                                                            @endforeach
                                                            @if ($isExpanded)
                                                                @foreach ($expandedExpenseSubAccounts as $option)
                                                                    @php $isSelected = (int) $selectedId === (int) $option['id']; @endphp
                                                                    <button type="button"
                                                                        wire:click="selectDebitSubAccount({{ $line['id'] }}, {{ $option['id'] }})"
                                                                        @class([
                                                                            'px-2.5 py-1 text-xs font-medium rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                            'bg-action-primary text-action-primary-fg border-transparent font-semibold ring-2 ring-action-primary/50 shadow-sm hover:bg-action-primary-hover' => $isSelected,
                                                                            'bg-surface text-content border-line hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isSelected,
                                                                        ])>
                                                                        {{ $option['label'] }}
                                                                    </button>
                                                                @endforeach
                                                            @endif
                                                            @if (! empty($expandedExpenseSubAccounts))
                                                                <button type="button"
                                                                    wire:click="togglePickerExpanded({{ $line['id'] }})"
                                                                    class="px-2.5 py-1 text-xs font-medium rounded-control border border-line bg-surface text-content-muted hover:bg-surface-muted hover:border-content-muted hover:text-content focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                                    {{ $isExpanded ? __('credit_cards.show.register.hide_more') : __('credit_cards.show.register.show_more') }}
                                                                </button>
                                                            @endif
                                                        </div>
                                                        <input type="text"
                                                            wire:model.defer="lineForms.{{ $line['id'] }}.memo"
                                                            placeholder="{{ __('credit_cards.show.register.memo_placeholder') }}"
                                                            class="w-full rounded-control border border-line bg-surface px-3 py-1.5 text-sm text-content placeholder:text-content-muted hover:border-content-muted focus:outline-none focus:ring-2 focus:ring-focus focus:border-transparent" />
                                                        @error('lineForms.'.$line['id'])
                                                            <p class="text-xs text-status-danger">{{ $message }}</p>
                                                        @enderror
                                                        @error('lineForms.'.$line['id'].'.debit_sub_account_id')
                                                            <p class="text-xs text-status-danger">{{ $message }}</p>
                                                        @enderror
                                                    </div>
                                                @elseif ($line['is_registered'])
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="inline-flex items-center gap-1 rounded-badge bg-status-success text-status-success-fg border border-status-success-border px-2.5 py-1 text-xs font-semibold">
                                                            <span aria-hidden="true">✓</span>
                                                            {{ $line['registered_account_label'] ?? $line['status_label'] }}
                                                        </span>
                                                        @if ($line['memo'])
                                                            <span class="text-xs text-content-muted">{{ $line['memo'] }}</span>
                                                        @endif
                                                        @error('lineForms.'.$line['id'])
                                                            <p class="w-full text-xs text-status-danger">{{ $message }}</p>
                                                        @enderror
                                                    </div>
                                                @else
                                                    <span class="rounded-badge border border-line bg-surface-muted px-2.5 py-1 text-xs text-content">
                                                        {{ $line['status_label'] }}
                                                    </span>
                                                @endif
                                            </td>

                                            {{-- 家事按分 --}}
                                            @if ($showBusinessRatioColumn)
                                                <td wire:key="td-ratio-{{ $line['id'] }}" class="w-px whitespace-nowrap px-3 py-3 align-middle text-right">
                                                    @if ($line['is_unreviewed'])
                                                        <div class="inline-flex items-center gap-1">
                                                            <input type="text" inputmode="numeric" pattern="\d*" maxlength="3"
                                                                wire:model.defer="lineForms.{{ $line['id'] }}.business_ratio"
                                                                class="w-14 rounded-control border border-line bg-surface px-2 py-1 text-sm text-right tabular-nums text-content hover:border-content-muted focus:outline-none focus:ring-2 focus:ring-focus focus:border-transparent" />
                                                            <span class="text-xs text-content-muted">%</span>
                                                        </div>
                                                    @else
                                                        <span class="text-xs text-content-muted">—</span>
                                                    @endif
                                                </td>
                                            @endif

                                            {{-- 登録アクション (1カラム、垂直中央) --}}
                                            <td class="w-px whitespace-nowrap px-3 py-3 text-center align-middle">
                                                @if ($line['is_unreviewed'])
                                                    <div class="flex flex-col items-center gap-1">
                                                        <x-ui.button variant="primary"
                                                            wire:click="registerLine({{ $line['id'] }})"
                                                            :disabled="$selectedId === null"
                                                            class="px-3 py-1.5 text-xs">
                                                            {{ __('credit_cards.show.register.submit') }}
                                                        </x-ui.button>
                                                        @if ($hasPendingSelection)
                                                            <span class="inline-flex items-center gap-1 text-[10px] font-medium text-status-warning-fg">
                                                                <span class="h-1.5 w-1.5 rounded-full bg-status-warning-fg animate-pulse" aria-hidden="true"></span>
                                                                {{ __('credit_cards.show.register.unsaved') }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                @elseif ($line['is_registered'])
                                                    <x-ui.button variant="secondary"
                                                        wire:click="cancelLineRegistration({{ $line['id'] }})"
                                                        wire:confirm="{{ __('credit_cards.show.register.cancel_confirm') }}"
                                                        class="px-3 py-1.5 text-xs">
                                                        {{ __('credit_cards.show.register.cancel') }}
                                                    </x-ui.button>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ $columnCount }}" class="px-4 py-8 text-center text-sm text-content-muted">
                                                {{ __('credit_cards.show.no_lines') }}
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </x-ui.tab-panel>
                </div>
            </div>
        @endif
    </div>

</div>
