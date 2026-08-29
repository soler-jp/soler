@php
    $sourceBadgeClasses = 'inline-flex items-center rounded-badge border border-line bg-surface-muted px-2 py-0.5 text-[10px] font-medium text-content-muted';
    $toggleLabelClasses = 'inline-flex items-center gap-1 text-[11px] text-content-muted';
    $inputClasses = 'w-full rounded-control border border-line bg-surface px-2 py-1 text-xs text-content disabled:bg-surface-muted disabled:text-content-muted';
    $sectionLabelClasses = 'text-[11px] font-semibold text-content-muted';
@endphp

<tbody class="align-top">
    @if ($isRevenueProposal && $revenueJournalContext['enabled'])
        @include('livewire.pages.proposal-review.revenue-row')
    @else
        <tr @class([
            'border-b border-line',
            'bg-surface-muted/40' => $isFinalized,
        ])>
            <td class="whitespace-nowrap px-4 py-4">
                <div class="space-y-2">
                    <div class="text-xs font-semibold text-content-muted">
                        #{{ $proposal->line_order }}
                    </div>
                    <x-ui.option-group
                        variant="segmented"
                        :options="$proposalCategoryOptions"
                        :selected="$selectedProposalCategory"
                        wire-set="selectedProposalCategory"
                        class="w-full" />
                </div>
            </td>

            <td class="px-4 py-4">
                <div class="space-y-1 min-w-[7.5rem]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.date') }}</span>
                        <span class="{{ $sourceBadgeClasses }}">{{ __('proposals.review.source_badges.'.$reviewView['date']['source']) }}</span>
                    </div>
                    <label class="{{ $toggleLabelClasses }}">
                        <input type="checkbox" wire:model.live="transactionForm.date.is_overridden" class="rounded border-line" />
                        {{ __('proposals.review.labels.override_toggle') }}
                    </label>
                    <input type="date" wire:model="transactionForm.date.value"
                        @if (! $transactionForm['date']['is_overridden']) disabled @endif
                        class="{{ $inputClasses }} max-w-[7.5rem]" />
                </div>
            </td>

            <td class="px-4 py-4">
                <div class="space-y-1 min-w-[14rem]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.description') }}</span>
                        <span class="{{ $sourceBadgeClasses }}">{{ __('proposals.review.source_badges.'.$reviewView['description']['source']) }}</span>
                    </div>
                    <label class="{{ $toggleLabelClasses }}">
                        <input type="checkbox" wire:model.live="transactionForm.description.is_overridden" class="rounded border-line" />
                        {{ __('proposals.review.labels.override_toggle') }}
                    </label>
                    <input type="text" wire:model="transactionForm.description.value"
                        @if (! $transactionForm['description']['is_overridden']) disabled @endif
                        class="{{ $inputClasses }}" />
                </div>
            </td>

            <td class="px-4 py-4">
                <div class="min-w-[18rem] space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($counterpartyRegistrationState['tone'] === 'success')
                            <span class="inline-flex items-center rounded-badge border border-status-success-border bg-status-success px-2.5 py-1 text-xs font-semibold text-status-success-fg">
                                {{ $counterpartyRegistrationState['label'] }}
                            </span>
                        @endif
                        <span class="{{ $sourceBadgeClasses }}">
                            {{ __('proposals.review.source_badges.'.$reviewView['counterparty']['id']['source']) }}
                        </span>
                    </div>

                    <x-ui.option-group
                        variant="segmented"
                        :options="$counterpartyResolutionModeOptions"
                        :selected="$counterpartyResolutionMode"
                        wire-set="counterpartyResolutionMode" />

                    @if ($counterpartyResolutionMode === 'existing')
                        <div class="space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.counterparty_id') }}</span>
                                <label class="{{ $toggleLabelClasses }}">
                                    <input type="checkbox" wire:model.live="transactionForm.counterparty_id.is_overridden" class="rounded border-line" />
                                    {{ __('proposals.review.labels.override_toggle') }}
                                </label>
                            </div>
                            <select wire:model="transactionForm.counterparty_id.value"
                                @if (! $transactionForm['counterparty_id']['is_overridden']) disabled @endif
                                class="{{ $inputClasses }}">
                                <option value="">{{ __('proposals.review.labels.no_counterparty') }}</option>
                                @foreach ($counterpartyOptions as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ([
                                'counterparty_name' => __('proposals.review.labels.counterparty_name'),
                                'counterparty_formal_name' => __('proposals.review.labels.counterparty_formal_name'),
                            ] as $field => $label)
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="{{ $sectionLabelClasses }}">{{ $label }}</span>
                                        <span class="{{ $sourceBadgeClasses }}">
                                            {{ __('proposals.review.source_badges.'.$reviewView['counterparty'][str_replace('counterparty_', '', $field)]['source']) }}
                                        </span>
                                    </div>
                                    <label class="{{ $toggleLabelClasses }}">
                                        <input type="checkbox" wire:model.live="transactionForm.{{ $field }}.is_overridden" class="rounded border-line" />
                                        {{ __('proposals.review.labels.override_toggle') }}
                                    </label>
                                    <input type="text" wire:model="transactionForm.{{ $field }}.value"
                                        @if (! $transactionForm[$field]['is_overridden']) disabled @endif
                                        class="{{ $inputClasses }}" />
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </td>

            <td class="px-4 py-4">
                <div class="space-y-3 min-w-[16rem]">
                    @foreach ($reviewView['journal_proposals'] as $journal)
                        @php
                            $jid = $journal['id'];
                            $selectedSubAccountId = $journalForms[$jid]['sub_account_id']['is_overridden']
                                ? ($journalForms[$jid]['sub_account_id']['value'] !== '' ? (int) $journalForms[$jid]['sub_account_id']['value'] : null)
                                : $journal['sub_account']['value'];
                            $selectedMeta = $selectedSubAccountId === null ? null : ($subAccountMeta[$selectedSubAccountId] ?? null);
                            $selectedAccountName = $selectedMeta['account_name'] ?? $journal['sub_account']['display_value'];
                            $journalTone = $selectedAccountName === '仕入金額'
                                ? 'warning'
                                : (($selectedMeta['account_type'] ?? null) === \App\Models\Account::TYPE_REVENUE ? 'info' : 'neutral');
                            $journalLabel = $selectedAccountName === '仕入金額'
                                ? __('proposals.review.journal_categories.purchase')
                                : (($selectedMeta['account_type'] ?? null) === \App\Models\Account::TYPE_REVENUE
                                    ? __('proposals.review.journal_categories.revenue')
                                    : __('proposals.review.journal_categories.expense'));
                        @endphp
                        <div class="rounded-card border border-line p-3">
                            <div class="mb-3 flex flex-wrap items-center gap-2">
                                <span class="text-xs font-semibold text-content">#{{ $journal['line_order'] }}</span>
                                <span @class([
                                    'inline-flex items-center rounded-badge px-2.5 py-1 text-xs font-semibold border',
                                    'bg-status-warning text-status-warning-fg border-status-warning-border' => $journalTone === 'warning',
                                    'bg-status-info text-status-info-fg border-status-info-border' => $journalTone === 'info',
                                    'bg-surface-muted text-content border-line' => $journalTone === 'neutral',
                                ])>
                                    {{ $journalLabel }}
                                </span>
                            </div>

                            <div class="grid gap-3 lg:grid-cols-2">
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.side') }}</span>
                                        <span class="{{ $sourceBadgeClasses }}">{{ __('proposals.review.source_badges.'.$journal['side']['source']) }}</span>
                                    </div>
                                    <label class="{{ $toggleLabelClasses }}">
                                        <input type="checkbox" wire:model.live="journalForms.{{ $jid }}.side.is_overridden" class="rounded border-line" />
                                        {{ __('proposals.review.labels.override_toggle') }}
                                    </label>
                                    <select wire:model="journalForms.{{ $jid }}.side.value"
                                        @if (! $journalForms[$jid]['side']['is_overridden']) disabled @endif
                                        class="{{ $inputClasses }}">
                                        @foreach ($sideOptions as $side)
                                            <option value="{{ $side }}">{{ __('proposals.review.side_options.'.$side) }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.amount') }}</span>
                                        <span class="{{ $sourceBadgeClasses }}">{{ __('proposals.review.source_badges.'.$journal['amount']['source']) }}</span>
                                    </div>
                                    <label class="{{ $toggleLabelClasses }}">
                                        <input type="checkbox" wire:model.live="journalForms.{{ $jid }}.amount.is_overridden" class="rounded border-line" />
                                        {{ __('proposals.review.labels.override_toggle') }}
                                    </label>
                                    <input type="number" min="0" wire:model="journalForms.{{ $jid }}.amount.value"
                                        @if (! $journalForms[$jid]['amount']['is_overridden']) disabled @endif
                                        class="{{ $inputClasses }} text-right" />
                                </div>

                                <div class="space-y-1 lg:col-span-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.sub_account_id') }}</span>
                                        <span class="{{ $sourceBadgeClasses }}">{{ __('proposals.review.source_badges.'.$journal['sub_account']['source']) }}</span>
                                    </div>
                                    <label class="{{ $toggleLabelClasses }}">
                                        <input type="checkbox" wire:model.live="journalForms.{{ $jid }}.sub_account_id.is_overridden" class="rounded border-line" />
                                        {{ __('proposals.review.labels.override_toggle') }}
                                    </label>
                                    <select wire:model="journalForms.{{ $jid }}.sub_account_id.value"
                                        @if (! $journalForms[$jid]['sub_account_id']['is_overridden']) disabled @endif
                                        class="{{ $inputClasses }}">
                                        <option value="">{{ __('proposals.review.labels.not_specified') }}</option>
                                        @foreach ($subAccountOptions as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="space-y-1 lg:col-span-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.tax_type') }}</span>
                                        <span class="{{ $sourceBadgeClasses }}">{{ __('proposals.review.source_badges.'.$journal['tax_type']['source']) }}</span>
                                    </div>
                                    <label class="{{ $toggleLabelClasses }}">
                                        <input type="checkbox" wire:model.live="journalForms.{{ $jid }}.tax_type.is_overridden" class="rounded border-line" />
                                        {{ __('proposals.review.labels.override_toggle') }}
                                    </label>
                                    <select wire:model="journalForms.{{ $jid }}.tax_type.value"
                                        @if (! $journalForms[$jid]['tax_type']['is_overridden']) disabled @endif
                                        class="{{ $inputClasses }}">
                                        <option value="">{{ __('proposals.review.labels.not_specified') }}</option>
                                        @foreach ($taxTypeOptions as $type)
                                            <option value="{{ $type }}">{{ __('transactions.journal_form.tax_type_labels.'.$type) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </td>

            <td class="px-4 py-4">
                <div class="text-xs text-content-muted">-</div>
            </td>

            <td class="px-4 py-4">
                <div class="flex min-w-[11rem] flex-col gap-2">
                    <x-ui.button wire:click="approve" :disabled="$isFinalized">
                        {{ $approveActionLabel }}
                    </x-ui.button>
                    <x-ui.button variant="secondary" wire:click="reject" :disabled="$isFinalized"
                        wire:confirm="{{ __('proposals.review.actions.reject') }}?">
                        {{ __('proposals.review.actions.reject') }}
                    </x-ui.button>
                </div>
            </td>
        </tr>
    @endif

    @if ($errorMessage)
        <tr class="border-b border-line bg-status-danger">
            <td colspan="7" class="px-4 py-3 text-sm text-status-danger-fg">
                {{ $errorMessage }}
            </td>
        </tr>
    @endif

    @if ($flashMessage)
        <tr class="border-b border-line bg-status-success">
            <td colspan="7" class="px-4 py-3 text-sm text-status-success-fg">
                {{ $flashMessage }}
            </td>
        </tr>
    @endif
</tbody>
