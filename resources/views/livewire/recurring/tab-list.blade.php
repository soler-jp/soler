<div class="space-y-6">
    <div class="space-y-0">
        <div class="overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            <x-ui.tab-list class="px-0 pt-0">
                @foreach ($plans as $plan)
                    <x-ui.tab
                        :active="$selectedPlan && $selectedPlan->id === $plan->id"
                        wire:click="selectPlan({{ $plan->id }})"
                    >
                        {{ $plan->name }}
                    </x-ui.tab>
                @endforeach
            </x-ui.tab-list>
        </div>

        <x-ui.tab-panel>
            <div class="overflow-x-auto rounded-control border border-line">
                <table class="min-w-full table-auto text-sm">
                    <thead class="border-b border-line bg-surface-muted text-content">
                        <tr>
                            <th class="w-36 px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-content-muted">{{ __('recurring_expense_realizations.table.date') }}</th>
                            <th class="w-32 px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-content-muted">{{ __('recurring_expense_realizations.table.amount') }}</th>
                            <th class="w-24 px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-content-muted">{{ __('recurring_expense_realizations.table.business_ratio') }}</th>
                            <th class="w-32 px-3 py-3 text-right text-xs font-semibold uppercase tracking-wide text-content-muted">{{ __('recurring_expense_realizations.table.business_expense') }}</th>
                            <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wide text-content-muted">{{ __('recurring_expense_realizations.table.credit_account') }}</th>
                            <th class="w-px whitespace-nowrap px-3 py-3 text-right text-xs font-semibold uppercase tracking-wide text-content-muted">{{ __('recurring_expense_realizations.table.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($transactions as $tx)
                            @php $isSkipped = $tx->is_planned && $tx->is_skipped; @endphp
                            <tr wire:key="recurring-tx-{{ $tx->id }}"
                                @class([
                                    'bg-surface',
                                    'text-content' => ! $isSkipped,
                                    'bg-surface-muted text-content-muted' => $isSkipped,
                                ])>
                                <form wire:submit.prevent="confirm({{ $tx->id }})" class="contents">
                                    {{-- 日付 --}}
                                    <td class="w-36 px-3 py-3 align-middle">
                                        @if ($tx->is_planned && ! $tx->is_skipped)
                                            <input type="date"
                                                wire:model.defer="inputs.{{ $tx->id }}.date"
                                                class="w-full rounded-control border border-line bg-surface px-2 py-1 text-xs text-content hover:border-content-muted focus:outline-none focus:ring-2 focus:ring-focus focus:border-transparent" />
                                        @else
                                            <span class="tabular-nums">{{ $tx->date->format('Y/m/d') }}</span>
                                        @endif
                                    </td>

                                    {{-- 金額 --}}
                                    <td class="w-32 px-3 py-3 align-middle">
                                        @if ($tx->is_planned && ! $tx->is_skipped)
                                            <x-ui.amount-input wire:model.defer="inputs.{{ $tx->id }}.amount" class="px-2 py-1 text-xs" />
                                        @elseif ($isSkipped)
                                            <span class="text-xs text-content-muted">—</span>
                                        @else
                                            <span class="tabular-nums">¥{{ number_format($tx->total_amount) }}</span>
                                        @endif
                                    </td>

                                    {{-- 事業割合 --}}
                                    <td class="w-24 px-3 py-3 align-middle">
                                        @if ($tx->is_planned && ! $tx->is_skipped)
                                            <div class="inline-flex items-center gap-1">
                                                <input type="text" inputmode="numeric" pattern="\d*" maxlength="3"
                                                    wire:model.defer="inputs.{{ $tx->id }}.business_ratio"
                                                    class="w-14 rounded-control border border-line bg-surface px-2 py-1 text-xs text-right tabular-nums text-content hover:border-content-muted focus:outline-none focus:ring-2 focus:ring-focus focus:border-transparent" />
                                                <span class="text-xs text-content-muted">%</span>
                                            </div>
                                        @elseif ($isSkipped)
                                            <span class="text-xs text-content-muted">—</span>
                                        @else
                                            <span class="tabular-nums">{{ $tx->business_ratio !== null ? $tx->business_ratio.'%' : '—' }}</span>
                                        @endif
                                    </td>

                                    {{-- 経費額 --}}
                                    <td class="w-32 px-3 py-3 text-right align-middle">
                                        @if ($isSkipped)
                                            <span class="text-xs text-content-muted">—</span>
                                        @else
                                            <span class="tabular-nums font-semibold">¥{{ number_format($tx->business_expense_amount) }}</span>
                                        @endif
                                    </td>

                                    {{-- 支払元 --}}
                                    <td class="px-3 py-3 align-middle">
                                        @if ($tx->is_planned && ! $tx->is_skipped)
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                @foreach ($creditAccounts as $group)
                                                    @foreach ($group->subAccounts as $subAccount)
                                                        @php
                                                            $selected = data_get($inputs, "{$tx->id}.credit_sub_account_id") == $subAccount->id;
                                                        @endphp
                                                        <button type="button"
                                                            wire:click="$set('inputs.{{ $tx->id }}.credit_sub_account_id', {{ $subAccount->id }})"
                                                            @class([
                                                                'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                                                'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $selected,
                                                                'bg-surface text-content border-line font-medium hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $selected,
                                                            ])>
                                                            @if ($selected)
                                                                <span class="text-brand" aria-hidden="true">✓</span>
                                                            @endif
                                                            {{ $subAccount->displayName }}
                                                        </button>
                                                    @endforeach
                                                @endforeach
                                            </div>
                                            @error("inputs.{$tx->id}.credit_sub_account_id")
                                                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                                            @enderror
                                        @elseif ($isSkipped)
                                            <span class="text-xs text-content-muted">—</span>
                                        @else
                                            <span>{{ $tx->credit_accounts_label ?? '—' }}</span>
                                        @endif
                                    </td>

                                    {{-- 操作 --}}
                                    <td class="w-px whitespace-nowrap px-3 py-3 align-middle">
                                        <div class="flex items-center justify-end gap-1.5">
                                            @if ($tx->is_planned && ! $tx->is_skipped)
                                                <button type="button"
                                                    wire:click="skip({{ $tx->id }})"
                                                    class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-control border border-line bg-surface text-content-muted hover:bg-surface-muted hover:border-content-muted hover:text-content focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                    {{ __('recurring_expense_realizations.actions.skip') }}
                                                </button>
                                                <button type="submit"
                                                    class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold rounded-control bg-action-primary text-action-primary-fg shadow-sm hover:bg-action-primary-hover focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                    {{ __('recurring_expense_realizations.actions.confirm') }}
                                                    <span aria-hidden="true">→</span>
                                                </button>
                                            @elseif ($isSkipped)
                                                <span class="inline-flex items-center rounded-badge border border-line bg-surface-muted px-2.5 py-1 text-xs font-medium text-content-muted">
                                                    {{ __('recurring_expense_realizations.status.skipped') }}
                                                </span>
                                                <button type="button"
                                                    wire:click="unskip({{ $tx->id }})"
                                                    class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-control border border-line bg-surface text-content-muted hover:bg-surface-muted hover:border-content-muted hover:text-content focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                                                    {{ __('recurring_expense_realizations.actions.unskip') }}
                                                </button>
                                            @else
                                                <span class="inline-flex items-center gap-1 rounded-badge bg-status-success text-status-success-fg border border-status-success-border px-2.5 py-1 text-xs font-semibold">
                                                    <span aria-hidden="true">✓</span>
                                                    {{ __('recurring_expense_realizations.status.confirmed') }}
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </form>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-content-muted">
                                    {{ __('recurring_expense_realizations.empty') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.tab-panel>
    </div>
</div>
