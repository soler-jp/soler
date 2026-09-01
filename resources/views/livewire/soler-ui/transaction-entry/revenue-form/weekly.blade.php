<div>
    <x-ui.card variant="revenue" class="overflow-visible">
        <x-ui.card-header variant="revenue">
            {{ __('transactions.weekly_revenue_form.title') }}
        </x-ui.card-header>

        <div class="space-y-4 p-4">
            @if (session()->has('weekly_revenue_message'))
                <x-ui.alert variant="success">{{ session('weekly_revenue_message') }}</x-ui.alert>
            @endif

            @if (session()->has('weekly_revenue_error'))
                <x-ui.alert variant="danger">{{ session('weekly_revenue_error') }}</x-ui.alert>
            @endif

            <div class="grid gap-3 lg:grid-cols-[auto,auto,1fr] lg:items-end">
                <x-ui.field
                    :label="__('transactions.weekly_revenue_form.fields.week_start_date')"
                    :error="$errors->first('week_start_date')">
                    <div class="flex items-center gap-2">
                        <x-ui.button type="button" variant="secondary" wire:click="previousWeek" class="whitespace-nowrap">
                            {{ __('transactions.weekly_revenue_form.actions.previous_week') }}
                        </x-ui.button>
                        <input type="date" wire:model.live="week_start_date"
                            class="block w-full min-w-[10rem] rounded-control border border-line bg-surface px-3 py-2 text-sm text-content focus:outline-none focus:ring-2 focus:ring-focus">
                        <x-ui.button type="button" variant="secondary" wire:click="nextWeek" class="whitespace-nowrap">
                            {{ __('transactions.weekly_revenue_form.actions.next_week') }}
                        </x-ui.button>
                    </div>
                </x-ui.field>

                @php
                    $receiptOptionsMap = collect($receipt_options)
                        ->mapWithKeys(fn (array $option): array => [$option['id'] => $option['label']])
                        ->all();
                @endphp

                <x-ui.field
                    :label="__('transactions.weekly_revenue_form.fields.default_receipt_sub_account_id')"
                    :error="$errors->first('default_receipt_sub_account_id')">
                    <x-ui.option-group
                        variant="segmented"
                        :options="$receiptOptionsMap"
                        :selected="$default_receipt_sub_account_id"
                        wire-set="default_receipt_sub_account_id" />
                </x-ui.field>

                <x-ui.field
                    :label="__('transactions.weekly_revenue_form.fields.default_note')"
                    :error="$errors->first('default_note')">
                    <input type="text" wire:model.defer="default_note"
                        placeholder="{{ __('transactions.weekly_revenue_form.placeholders.default_note') }}"
                        class="block w-full rounded-control border border-line bg-surface px-3 py-2 text-sm text-content focus:outline-none focus:ring-2 focus:ring-focus">
                </x-ui.field>
            </div>

            @error('days')
                <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
            @enderror

            <p class="text-xs text-content-muted">{{ __('transactions.weekly_revenue_form.notices.taxable_only') }}</p>

            <div class="overflow-x-auto rounded-card border border-line">
                <table class="w-full table-fixed border-collapse text-sm text-content">
                    <colgroup>
                        <col class="w-28">
                        <col class="w-80">
                        <col class="w-28">
                        <col class="w-28">
                        <col class="w-24">
                        <col class="w-14">
                        <col>
                        <col class="w-16">
                    </colgroup>
                    <thead class="bg-surface-muted">
                        <tr>
                            <th class="border-b border-line px-2 py-2 text-left font-semibold">{{ __('transactions.weekly_revenue_form.columns.date') }}</th>
                            <th class="border-b border-line px-2 py-2 text-left font-semibold">{{ __('transactions.weekly_revenue_form.columns.receipt') }}</th>
                            <th class="border-b border-line px-2 py-2 text-right font-semibold">{{ __('transactions.weekly_revenue_form.columns.amount_8') }}</th>
                            <th class="border-b border-line px-2 py-2 text-right font-semibold">{{ __('transactions.weekly_revenue_form.columns.amount_10') }}</th>
                            <th class="border-b border-line px-2 py-2 text-right font-semibold">{{ __('transactions.weekly_revenue_form.columns.total') }}</th>
                            <th class="border-b border-line px-2 py-2"></th>
                            <th class="border-b border-line px-2 py-2 text-left font-semibold">{{ __('transactions.weekly_revenue_form.columns.note') }}</th>
                            <th class="border-b border-line px-2 py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($days as $dayIndex => $day)
                            @php
                                $entries = $day['entries'];
                                $entryCount = count($entries);
                                $dayTotal = $this->dayTotal($dayIndex);
                                $registered = $this->registeredEntriesForDay($dayIndex);
                                $registeredCount = count($registered);
                                $registeredDayTotal = $this->registeredDayTotal($dayIndex);
                                $combinedDayTotal = $dayTotal + $registeredDayTotal;
                            @endphp

                            @foreach ($registered as $rIndex => $r)
                                @php
                                    $isFirstDayRow = $rIndex === 0;
                                    $rowBorder = $isFirstDayRow ? 'border-t-2 border-line' : 'border-t border-line';
                                @endphp
                                <tr wire:key="weekly-registered-{{ $r['id'] }}" class="bg-canvas {{ $rowBorder }}">
                                    <td class="px-2 py-1 align-middle">
                                        @if ($isFirstDayRow)
                                            <div class="font-semibold text-content">{{ $this->dayLabel($dayIndex) }}</div>
                                            @if ($combinedDayTotal > 0)
                                                <div class="text-xs text-content-muted tabular-nums">¥{{ number_format($combinedDayTotal) }}</div>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="px-2 py-1 align-middle text-sm text-content-muted">
                                        {{ $r['receipt_label'] }}
                                    </td>
                                    <td class="px-2 py-1 text-right tabular-nums text-sm text-content-muted">
                                        {{ $r['amount_8'] > 0 ? number_format($r['amount_8']) : '' }}
                                    </td>
                                    <td class="px-2 py-1 text-right tabular-nums text-sm text-content-muted">
                                        {{ $r['amount_10'] > 0 ? number_format($r['amount_10']) : '' }}
                                    </td>
                                    <td class="px-2 py-1 text-right tabular-nums text-sm text-content-muted">
                                        {{ number_format($r['total']) }}
                                    </td>
                                    <td class="px-1 py-1"></td>
                                    <td class="px-2 py-1 align-middle text-sm text-content-muted">
                                        <span class="mr-2 inline-flex items-center rounded-control bg-surface-muted px-1.5 py-0.5 text-[10px] font-medium text-content-muted">登録済</span>{{ $r['description'] }}
                                    </td>
                                    <td class="px-1 py-1"></td>
                                </tr>
                            @endforeach

                            @foreach ($entries as $entryIndex => $entry)
                                @php
                                    $isFirstInputOfDay = $entryIndex === 0;
                                    $isLastOfDay = $entryIndex === $entryCount - 1;
                                    $isFirstDayRow = $registeredCount === 0 && $isFirstInputOfDay;
                                    $rowBorder = $isFirstDayRow ? 'border-t-2 border-line' : 'border-t border-line';
                                @endphp
                                <tr wire:key="weekly-entry-{{ $entry['uuid'] }}" class="bg-surface {{ $rowBorder }}">
                                    <td class="px-2 py-1 align-middle">
                                        @if ($isFirstDayRow)
                                            <div class="font-semibold text-content">{{ $this->dayLabel($dayIndex) }}</div>
                                            @if ($combinedDayTotal > 0)
                                                <div class="text-xs text-content-muted tabular-nums">¥{{ number_format($combinedDayTotal) }}</div>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="p-1 align-middle">
                                        <x-ui.option-group
                                            variant="segmented"
                                            :options="$receiptOptionsMap"
                                            :selected="$entry['receipt_sub_account_id']"
                                            :wire-set="'days.'.$dayIndex.'.entries.'.$entryIndex.'.receipt_sub_account_id'" />
                                        @error("days.$dayIndex.entries.$entryIndex.receipt_sub_account_id")
                                            <p class="mt-1 px-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="p-1 align-middle">
                                        <x-ui.amount-input
                                            wire:model.blur="days.{{ $dayIndex }}.entries.{{ $entryIndex }}.amount_8" />
                                        @error("days.$dayIndex.entries.$entryIndex.amount_8")
                                            <p class="mt-1 px-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="p-1 align-middle">
                                        <x-ui.amount-input
                                            wire:model.blur="days.{{ $dayIndex }}.entries.{{ $entryIndex }}.amount_10" />
                                        @error("days.$dayIndex.entries.$entryIndex.amount_10")
                                            <p class="mt-1 px-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="px-2 py-1 text-right tabular-nums text-content-muted">
                                        {{ number_format($this->entryTotalAmount($dayIndex, $entryIndex)) }}
                                    </td>
                                    <td class="px-1 py-1 align-middle">
                                        @if ($isLastOfDay)
                                            <button type="button" wire:click="addEntry({{ $dayIndex }})"
                                                title="{{ __('transactions.weekly_revenue_form.actions.add_row') }}"
                                                aria-label="{{ __('transactions.weekly_revenue_form.actions.add_row') }}"
                                                class="inline-flex items-center gap-0.5 rounded-control border border-line bg-canvas px-1.5 py-0.5 text-xs font-medium text-content-muted hover:bg-surface-muted hover:text-action-primary">
                                                <x-ui.icon name="plus" class="h-3 w-3" />
                                                <span>行</span>
                                            </button>
                                        @endif
                                    </td>
                                    <td class="p-1 align-middle">
                                        <x-ui.input
                                            wire:model.defer="days.{{ $dayIndex }}.entries.{{ $entryIndex }}.note"
                                            placeholder="{{ __('transactions.weekly_revenue_form.placeholders.note') }}" />
                                        @error("days.$dayIndex.entries.$entryIndex.note")
                                            <p class="mt-1 px-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="px-1 py-1 align-middle">
                                        <div class="flex items-center justify-end">
                                            @if ($entryCount > 1)
                                                <button type="button"
                                                    wire:click="removeEntry({{ $dayIndex }}, {{ $entryIndex }})"
                                                    title="{{ __('transactions.weekly_revenue_form.actions.remove_row') }}"
                                                    aria-label="{{ __('transactions.weekly_revenue_form.actions.remove_row') }}"
                                                    class="flex h-6 w-6 items-center justify-center rounded-control text-base leading-none text-content-muted hover:bg-surface-muted hover:text-status-danger-fg">
                                                    &times;
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                    <tfoot class="bg-surface-muted">
                        <tr>
                            <th colspan="4" class="border-t-2 border-line px-2 py-2 text-right text-base font-semibold">{{ __('transactions.weekly_revenue_form.labels.week_total') }}</th>
                            <td class="border-t-2 border-line px-2 py-2 text-right text-base font-semibold tabular-nums">¥{{ number_format($this->weekTotal() + $this->registeredWeekTotal()) }}</td>
                            <td colspan="3" class="border-t-2 border-line px-2 py-2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="flex justify-end">
                <x-ui.button variant="confirm" type="button" wire:click="submit" class="min-w-[12rem]">
                    {{ __('transactions.weekly_revenue_form.actions.submit') }}
                </x-ui.button>
            </div>
        </div>
    </x-ui.card>
</div>
