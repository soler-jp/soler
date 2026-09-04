<div>
    <datalist id="counterparty-datalist">
        @foreach ($counterpartyOptions as $cpOption)
            <option value="{{ $cpOption['name'] }}"></option>
        @endforeach
    </datalist>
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
                            @endphp
                            <table class="min-w-full table-auto text-sm">
                                <thead class="border-b border-line bg-surface-muted text-content">
                                    <tr>
                                        <th class="w-px whitespace-nowrap px-3 py-3 text-left font-semibold">{{ __('credit_cards.show.table.used_on') }}</th>
                                        <th class="w-px whitespace-nowrap px-3 py-3 text-left font-semibold">{{ __('credit_cards.show.table.description') }}</th>
                                        <th class="w-px whitespace-nowrap px-3 py-3 text-right font-semibold">
                                            <div class="flex flex-col items-end leading-tight">
                                                <span>{{ __('credit_cards.show.table.amount') }}</span>
                                                @if ($isTaxable && $showTaxColumn)
                                                    <span class="text-xs font-normal text-content-muted">{{ __('credit_cards.show.table.tax') }}</span>
                                                @endif
                                                @if ($showBusinessRatioColumn)
                                                    <span class="text-xs font-normal text-content-muted">{{ __('credit_cards.show.table.business_ratio') }}</span>
                                                @endif
                                            </div>
                                        </th>
                                        <th class="w-full px-3 py-3 text-left font-semibold">{{ __('credit_cards.show.table.account') }}</th>
                                        <th class="w-px whitespace-nowrap px-3 py-3 text-left font-semibold">{{ __('credit_cards.show.table.payment_destination') }}</th>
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
                                                'counterparty_id' => null,
                                                'counterparty_candidate' => '',
                                                'counterparty_name' => '',
                                                'counterparty_none' => false,
                                            ];
                                            $selectedId = $form['debit_sub_account_id'] ?? null;
                                            $isExpanded = $expandedPickerLineId === $line['id'];
                                            $hasPendingSelection = $line['is_unreviewed'] && $selectedId !== null;
                                        @endphp
                                        <tr wire:key="credit-card-line-{{ $line['key'] }}"
                                            @class([
                                                'bg-surface',
                                                'text-content' => ! $line['is_out_of_range'],
                                                'text-content-muted' => $line['is_out_of_range'],
                                            ])>
                                            <td class="w-px whitespace-nowrap px-3 py-3 align-top tabular-nums">{{ $line['used_on'] }}</td>
                                            <td class="px-3 py-3 align-top">
                                                <div class="w-[27rem] break-all">{{ $line['description'] }}</div>
                                            </td>
                                            {{-- 金額 (+ 消費税 + 家事按分 の縦積み) --}}
                                            <td class="w-px whitespace-nowrap px-3 py-3 text-right align-top">
                                                <div class="flex flex-col items-end gap-1">
                                                    <span class="font-semibold tabular-nums">{{ $line['amount'] }}</span>

                                                    @if ($isTaxable && $showTaxColumn)
                                                        @if ($line['is_unreviewed'])
                                                            <div class="inline-flex rounded-control border border-line overflow-hidden bg-surface">
                                                                @foreach ($taxOptions as $taxKey => $taxLabel)
                                                                    @php $isTaxSelected = (string) $form['tax_option'] === (string) $taxKey; @endphp
                                                                    <button type="button"
                                                                        wire:click="$set('lineForms.{{ $line['id'] }}.tax_option', '{{ $taxKey }}')"
                                                                        @class([
                                                                            'px-2 py-0.5 text-xs font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1 focus-visible:z-10',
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
                                                    @endif

                                                    @if ($showBusinessRatioColumn)
                                                        @if ($line['is_unreviewed'])
                                                            <div class="inline-flex items-center gap-1">
                                                                <input type="text" inputmode="numeric" pattern="\d*" maxlength="3"
                                                                    wire:model.defer="lineForms.{{ $line['id'] }}.business_ratio"
                                                                    class="w-14 rounded-control border border-line bg-surface px-2 py-0.5 text-xs text-right tabular-nums text-content hover:border-content-muted focus:outline-none focus:ring-2 focus:ring-focus focus:border-transparent" />
                                                                <span class="text-xs text-content-muted">%</span>
                                                            </div>
                                                        @else
                                                            <span class="text-xs text-content-muted">—</span>
                                                        @endif
                                                    @endif
                                                </div>
                                            </td>

                                            {{-- 勘定科目 / メモ or ステータス --}}
                                            <td @if (! $line['is_registered']) colspan="2" @endif class="w-full px-3 py-3 align-top">
                                                @if ($line['is_out_of_range'])
                                                    <span class="text-xs text-content-muted italic">
                                                        {{ __('credit_cards.show.register.out_of_range', ['year' => $activeYearNumber]) }}
                                                    </span>
                                                @elseif ($line['is_unreviewed'])
                                                    @php
                                                        $selectedPlannedId = $form['recurring_planned_transaction_id'] ?? null;
                                                        /** @var ?\App\Data\CreditCardLineCounterpartyOptions $cpOptions */
                                                        $cpOptions = $line['counterparty_options'] ?? null;
                                                        $selection = \App\Data\CounterpartySelection::fromForm($form);
                                                        $exactSuggestionCpId = $cpOptions?->exactSuggestionCounterpartyId();
                                                        $isCounterpartyExpanded = $expandedCounterpartyLineId === $line['id'];
                                                        $existingCps = $cpOptions !== null
                                                            ? ($isCounterpartyExpanded ? $cpOptions->allCounterparties : $cpOptions->relevantCounterparties)
                                                            : [];
                                                        $dedupedParseCandidates = $cpOptions?->dedupedParseCandidates() ?? [];
                                                        $hasMoreExistingCps = $cpOptions !== null
                                                            && count($cpOptions->allCounterparties) > count($cpOptions->relevantCounterparties);
                                                    @endphp
                                                    <div class="space-y-2">

                                                        {{-- 取引先: [指定しない] [parse候補 dedup] [既存CP] [expand] [自由入力] --}}
                                                        @if ($cpOptions !== null)
                                                            <div class="flex flex-wrap items-center gap-1.5">
                                                                <span class="text-xs font-medium text-content-muted">{{ __('credit_cards.show.register.counterparty.label') }}</span>

                                                                {{-- 指定しない --}}
                                                                <button type="button"
                                                                    wire:click="setCounterpartyNone({{ $line['id'] }})"
                                                                    @class([
                                                                        'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                        'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $selection->noneChecked(),
                                                                        'bg-surface text-content-muted border-line hover:bg-surface-muted hover:border-content-muted hover:text-content' => ! $selection->noneChecked(),
                                                                    ])>
                                                                    @if ($selection->noneChecked())
                                                                        <span class="text-brand" aria-hidden="true">✓</span>
                                                                    @endif
                                                                    {{ __('credit_cards.show.register.counterparty.none_button') }}
                                                                </button>

                                                                {{-- parse候補 (既存 CP と同名は dedup 済み) --}}
                                                                @foreach ($dedupedParseCandidates as $candidate)
                                                                    @php $isChecked = $selection->parseCandidateChecked($candidate); @endphp
                                                                    <button type="button"
                                                                        wire:click="selectParseCandidate({{ $line['id'] }}, @js($candidate))"
                                                                        @class([
                                                                            'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                            'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $isChecked,
                                                                            'bg-surface text-content border-line font-medium hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isChecked,
                                                                        ])>
                                                                        @if ($isChecked)<span class="text-brand" aria-hidden="true">✓</span>@endif
                                                                        {{ $candidate }}
                                                                    </button>
                                                                @endforeach

                                                                {{-- expand toggle (位置固定: 常に CP 群の左) --}}
                                                                @if ($hasMoreExistingCps)
                                                                    <button type="button"
                                                                        wire:click="toggleCounterpartyExpanded({{ $line['id'] }})"
                                                                        class="px-2.5 py-1 text-xs font-medium rounded-control border border-line bg-surface text-content-muted hover:bg-surface-muted hover:border-content-muted hover:text-content focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                                        {{ $isCounterpartyExpanded ? __('credit_cards.show.register.counterparty.hide_all') : __('credit_cards.show.register.counterparty.show_all') }}
                                                                    </button>
                                                                @endif

                                                                {{-- 既存CP (関連のみ, expand で全件) --}}
                                                                @foreach ($existingCps as $cp)
                                                                    @php
                                                                        $isChecked = $selection->existingCounterpartyChecked((int) $cp['id'], $exactSuggestionCpId);
                                                                        $isLearned = $exactSuggestionCpId === (int) $cp['id'];
                                                                    @endphp
                                                                    <button type="button"
                                                                        wire:click="selectExistingCounterparty({{ $line['id'] }}, {{ $cp['id'] }})"
                                                                        @class([
                                                                            'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                            'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $isChecked,
                                                                            'bg-surface text-content border-line font-medium hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isChecked,
                                                                        ])>
                                                                        @if ($isChecked)<span class="text-brand" aria-hidden="true">✓</span>@endif
                                                                        {{ $cp['name'] }}
                                                                        @if ($isLearned)<span class="ml-0.5 text-[9px] text-content-muted">{{ __('credit_cards.show.register.counterparty.learned_badge') }}</span>@endif
                                                                    </button>
                                                                @endforeach

                                                                {{-- 自由入力 (同じ行の最後、狭い画面では折り返す) --}}
                                                                <input type="text"
                                                                    wire:model.live.debounce.500ms="lineForms.{{ $line['id'] }}.counterparty_name"
                                                                    list="counterparty-datalist"
                                                                    placeholder="{{ __('credit_cards.show.register.counterparty.name_placeholder') }}"
                                                                    class="flex-1 min-w-[10rem] rounded-control border border-line bg-surface px-2.5 py-1 text-xs text-content placeholder:text-content-muted hover:border-content-muted focus:outline-none focus:ring-2 focus:ring-focus focus:border-transparent" />
                                                            </div>

                                                            <div class="h-px bg-line/60"></div>
                                                        @endif

                                                        {{-- 勘定科目 (選択で登録ボタンが出る) --}}
                                                        <div class="flex flex-wrap items-center gap-1.5">
                                                            @foreach ($standardExpenseSubAccounts as $option)
                                                                @php $isSelected = (int) $selectedId === (int) $option['id']; @endphp
                                                                <button type="button"
                                                                    wire:click="selectDebitSubAccount({{ $line['id'] }}, {{ $option['id'] }})"
                                                                    @class([
                                                                        'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                        'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $isSelected,
                                                                        'bg-surface text-content border-line font-medium hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isSelected,
                                                                    ])>
                                                                    @if ($isSelected)
                                                                        <span class="text-brand" aria-hidden="true">✓</span>
                                                                    @endif
                                                                    {{ $option['label'] }}
                                                                </button>
                                                                @if ($isSelected)
                                                                    <button type="button"
                                                                        wire:click="registerLine({{ $line['id'] }})"
                                                                        class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold rounded-control bg-action-primary text-action-primary-fg shadow-sm hover:bg-action-primary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                                        {{ __('credit_cards.show.register.submit_verb') }}
                                                                        <span aria-hidden="true">→</span>
                                                                    </button>
                                                                @endif
                                                            @endforeach
                                                            @if ($isExpanded)
                                                                @foreach ($expandedExpenseSubAccounts as $option)
                                                                    @php $isSelected = (int) $selectedId === (int) $option['id']; @endphp
                                                                    <button type="button"
                                                                        wire:click="selectDebitSubAccount({{ $line['id'] }}, {{ $option['id'] }})"
                                                                        @class([
                                                                            'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                            'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $isSelected,
                                                                            'bg-surface text-content border-line font-medium hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isSelected,
                                                                        ])>
                                                                        @if ($isSelected)
                                                                            <span class="text-brand" aria-hidden="true">✓</span>
                                                                        @endif
                                                                        {{ $option['label'] }}
                                                                    </button>
                                                                    @if ($isSelected)
                                                                        <button type="button"
                                                                            wire:click="registerLine({{ $line['id'] }})"
                                                                            class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold rounded-control bg-action-primary text-action-primary-fg shadow-sm hover:bg-action-primary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                                            {{ __('credit_cards.show.register.submit_verb') }}
                                                                            <span aria-hidden="true">→</span>
                                                                        </button>
                                                                    @endif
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

                                                        @php
                                                            $recurringDefault = $line['recurring_options']['default'] ?? [];
                                                            $recurringExtra = $line['recurring_options']['extra'] ?? [];
                                                            $isRecurringExpanded = $expandedRecurringLineId === $line['id'];
                                                        @endphp
                                                        @if (! empty($recurringDefault) || ! empty($recurringExtra))
                                                            <div class="h-px bg-line/60"></div>
                                                            <div class="flex flex-wrap items-center gap-1.5">
                                                                @foreach ($recurringDefault as $recurringOption)
                                                                    @php $isPlanSelected = (int) $selectedPlannedId === (int) $recurringOption['id']; @endphp
                                                                    <button type="button"
                                                                        wire:click="selectRecurringPlannedTransaction({{ $line['id'] }}, {{ $recurringOption['id'] }})"
                                                                        @class([
                                                                            'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                            'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $isPlanSelected,
                                                                            'bg-surface text-content border-line font-medium hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isPlanSelected,
                                                                        ])>
                                                                        @if ($isPlanSelected)
                                                                            <span class="text-brand" aria-hidden="true">✓</span>
                                                                        @endif
                                                                        {{ __('credit_cards.show.register.recurring.chip_label', ['name' => $recurringOption['plan_name'], 'period' => $recurringOption['period_label']]) }}
                                                                    </button>
                                                                    @if ($isPlanSelected)
                                                                        <button type="button"
                                                                            wire:click="registerLine({{ $line['id'] }})"
                                                                            class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold rounded-control bg-action-primary text-action-primary-fg shadow-sm hover:bg-action-primary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                                            {{ __('credit_cards.show.register.submit_verb') }}
                                                                            <span aria-hidden="true">→</span>
                                                                        </button>
                                                                    @endif
                                                                @endforeach
                                                                @if ($isRecurringExpanded)
                                                                    @foreach ($recurringExtra as $recurringOption)
                                                                        @php $isPlanSelected = (int) $selectedPlannedId === (int) $recurringOption['id']; @endphp
                                                                        <button type="button"
                                                                            wire:click="selectRecurringPlannedTransaction({{ $line['id'] }}, {{ $recurringOption['id'] }})"
                                                                            @class([
                                                                                'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                                'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $isPlanSelected,
                                                                                'bg-surface text-content border-line font-medium hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isPlanSelected,
                                                                            ])>
                                                                            @if ($isPlanSelected)
                                                                                <span class="text-brand" aria-hidden="true">✓</span>
                                                                            @endif
                                                                            {{ __('credit_cards.show.register.recurring.chip_label', ['name' => $recurringOption['plan_name'], 'period' => $recurringOption['period_label']]) }}
                                                                        </button>
                                                                        @if ($isPlanSelected)
                                                                            <button type="button"
                                                                                wire:click="registerLine({{ $line['id'] }})"
                                                                                class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold rounded-control bg-action-primary text-action-primary-fg shadow-sm hover:bg-action-primary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                                                {{ __('credit_cards.show.register.submit_verb') }}
                                                                                <span aria-hidden="true">→</span>
                                                                            </button>
                                                                        @endif
                                                                    @endforeach
                                                                @endif
                                                                @if (! empty($recurringExtra))
                                                                    <button type="button"
                                                                        wire:click="toggleRecurringExpanded({{ $line['id'] }})"
                                                                        class="px-2.5 py-1 text-xs font-medium rounded-control border border-line bg-surface text-content-muted hover:bg-surface-muted hover:border-content-muted hover:text-content focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                                        {{ $isRecurringExpanded ? __('credit_cards.show.register.recurring.hide_more') : __('credit_cards.show.register.recurring.show_more') }}
                                                                    </button>
                                                                @endif
                                                            </div>
                                                        @endif

                                                        <div class="h-px bg-line/60"></div>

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
                                                        @error('lineForms.'.$line['id'].'.recurring_planned_transaction_id')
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
                                                        <button type="button"
                                                            wire:click="cancelLineRegistration({{ $line['id'] }})"
                                                            wire:confirm="{{ __('credit_cards.show.register.cancel_confirm') }}"
                                                            class="ml-auto inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-control border border-line bg-surface text-content-muted hover:bg-surface-muted hover:border-content-muted hover:text-content focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                            {{ __('credit_cards.show.register.cancel') }}
                                                        </button>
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
                                            @if ($line['is_registered'])
                                                <td class="w-px min-w-[10rem] px-3 py-3 align-top">
                                                    @if ($line['counterparty_name'])
                                                        <span class="whitespace-nowrap">{{ $line['counterparty_name'] }}</span>
                                                    @else
                                                        <span class="text-content-muted">—</span>
                                                    @endif
                                                </td>
                                            @endif

                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="px-4 py-8 text-center text-sm text-content-muted">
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
