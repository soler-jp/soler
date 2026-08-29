@php
    $debitJournalId = $revenueJournalContext['debit_journal_id'];
    $creditJournalId = $revenueJournalContext['credit_journal_id'];
    $changedBadgeClasses = 'inline-flex items-center rounded-badge border border-status-info-border bg-status-info px-2 py-0.5 text-[10px] font-semibold text-status-info-fg';
    $extractBadgeClasses = 'inline-flex items-center rounded-badge border border-line bg-surface-muted px-2 py-0.5 text-[10px] text-content-muted';
    $resetButtonClasses = 'inline-flex h-7 w-7 items-center justify-center rounded-control border border-line bg-surface text-content-muted transition hover:bg-surface-muted hover:text-content';
    $changedInputClasses = 'border-status-info-border bg-status-info/40';
    $numberInputClasses = '[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none';
@endphp

<tr @class([
    'border-b border-line',
    'bg-surface-muted/40' => $isFinalized,
])>
    <td class="whitespace-nowrap px-4 py-4">
        <x-ui.option-group
            variant="segmented"
            :options="['revenue' => __('proposals.review.journal_categories.revenue')]"
            selected="revenue"
            class="pointer-events-none" />
    </td>

    <td class="px-4 py-4">
        <div class="min-w-[10.5rem] space-y-1">
            <div class="flex items-center justify-between gap-2">
                <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.date') }}</span>
                @if ($this->revenueTransactionFieldIsChanged('date'))
                    <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <x-ui.input type="date" wire:model.live="transactionForm.date.value"
                    @class(['w-[10.5rem]', $changedInputClasses => $this->revenueTransactionFieldIsChanged('date')]) />
                @if ($this->revenueTransactionFieldIsChanged('date'))
                    <button type="button" wire:click="resetRevenueTransactionField('date')"
                        class="{{ $resetButtonClasses }}"
                        aria-label="{{ __('proposals.review.actions.reset_field') }}">
                        <x-ui.icon name="arrow-path" class="h-4 w-4" />
                    </button>
                @endif
            </div>
            <div class="{{ $extractBadgeClasses }}">
                {{ $this->revenueTransactionExtractedDisplay('date') }}
            </div>
        </div>
    </td>

    <td class="px-4 py-4">
        <div class="space-y-1 min-w-[14rem]">
            <div class="flex items-center justify-between gap-2">
                <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.description') }}</span>
                @if ($this->revenueTransactionFieldIsChanged('description'))
                    <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <x-ui.input type="text" wire:model.live.debounce.250ms="transactionForm.description.value"
                    @class([$changedInputClasses => $this->revenueTransactionFieldIsChanged('description')]) />
                @if ($this->revenueTransactionFieldIsChanged('description'))
                    <button type="button" wire:click="resetRevenueTransactionField('description')"
                        class="{{ $resetButtonClasses }}"
                        aria-label="{{ __('proposals.review.actions.reset_field') }}">
                        <x-ui.icon name="arrow-path" class="h-4 w-4" />
                    </button>
                @endif
            </div>
            <div class="{{ $extractBadgeClasses }}">
                {{ $this->revenueTransactionExtractedDisplay('description') }}
            </div>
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
                        @if ($this->revenueTransactionFieldIsChanged('counterparty_id'))
                            <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                        @endif
                    </div>
                    <div class="flex items-start gap-2">
                        <select wire:model.change="transactionForm.counterparty_id.value"
                            @class([$inputClasses, $changedInputClasses => $this->revenueTransactionFieldIsChanged('counterparty_id')])>
                            <option value="">{{ __('proposals.review.labels.no_counterparty') }}</option>
                            @foreach ($counterpartyOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        @if ($this->revenueTransactionFieldIsChanged('counterparty_id'))
                            <button type="button" wire:click="resetRevenueTransactionField('counterparty_id')"
                                class="{{ $resetButtonClasses }}"
                                aria-label="{{ __('proposals.review.actions.reset_field') }}">
                                <x-ui.icon name="arrow-path" class="h-4 w-4" />
                            </button>
                        @endif
                    </div>
                    <div class="{{ $extractBadgeClasses }}">
                        {{ $this->revenueTransactionExtractedDisplay('counterparty_id') }}
                    </div>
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
                                @if ($this->revenueTransactionFieldIsChanged($field))
                                    <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                <x-ui.input type="text" wire:model.live.debounce.250ms="transactionForm.{{ $field }}.value"
                                    @class([$changedInputClasses => $this->revenueTransactionFieldIsChanged($field)]) />
                                @if ($this->revenueTransactionFieldIsChanged($field))
                                    <button type="button" wire:click="resetRevenueTransactionField('{{ $field }}')"
                                        class="{{ $resetButtonClasses }}"
                                        aria-label="{{ __('proposals.review.actions.reset_field') }}">
                                        <x-ui.icon name="arrow-path" class="h-4 w-4" />
                                    </button>
                                @endif
                            </div>
                            <div class="{{ $extractBadgeClasses }}">
                                {{ $this->revenueTransactionExtractedDisplay($field) }}
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </td>

    <td class="px-4 py-4">
        <div class="min-w-[16rem] space-y-3">
            <div class="space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.gross_amount') }}</span>
                    @if ($this->revenueJournalFieldIsChanged($creditJournalId, 'amount'))
                        <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.input type="number" min="0" wire:model.live="journalForms.{{ $creditJournalId }}.amount.value"
                        @class(['max-w-[10rem] text-right', $numberInputClasses, $changedInputClasses => $this->revenueJournalFieldIsChanged($creditJournalId, 'amount')]) />
                    @if ($this->revenueJournalFieldIsChanged($creditJournalId, 'amount'))
                        <button type="button" wire:click="resetRevenueJournalField({{ $creditJournalId }}, 'amount')"
                            class="{{ $resetButtonClasses }}"
                            aria-label="{{ __('proposals.review.actions.reset_field') }}">
                            <x-ui.icon name="arrow-path" class="h-4 w-4" />
                        </button>
                    @endif
                </div>
                <div class="{{ $extractBadgeClasses }}">
                    {{ $this->revenueJournalExtractedDisplay($creditJournalId, 'amount') }}
                </div>
            </div>

            <div class="space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.tax_type') }}</span>
                    @if ($this->revenueJournalFieldIsChanged($creditJournalId, 'tax_type'))
                        <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <div @class([
                        'min-w-0 flex-1',
                        'rounded-card border border-status-info-border bg-status-info/40 p-1' => $this->revenueJournalFieldIsChanged($creditJournalId, 'tax_type'),
                    ])>
                        <x-ui.option-group
                            variant="segmented"
                            :options="$revenueTaxOptions"
                            :selected="$journalForms[$creditJournalId]['tax_type']['value']"
                            wire-set="journalForms.{{ $creditJournalId }}.tax_type.value" />
                    </div>
                    @if ($this->revenueJournalFieldIsChanged($creditJournalId, 'tax_type'))
                        <button type="button" wire:click="resetRevenueJournalField({{ $creditJournalId }}, 'tax_type')"
                            class="{{ $resetButtonClasses }}"
                            aria-label="{{ __('proposals.review.actions.reset_field') }}">
                            <x-ui.icon name="arrow-path" class="h-4 w-4" />
                        </button>
                    @endif
                </div>
                <div class="{{ $extractBadgeClasses }}">
                    {{ $this->revenueJournalExtractedDisplay($creditJournalId, 'tax_type') }}
                </div>
            </div>
        </div>
    </td>

    <td class="px-4 py-4">
        <div class="min-w-[18rem] space-y-1">
            <div class="flex items-center justify-between gap-2">
                <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.receipt_sub_account_id') }}</span>
                @if ($this->revenueJournalFieldIsChanged($debitJournalId, 'sub_account_id'))
                    <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                @endif
            </div>
            <div class="flex items-start gap-2">
                <div @class([
                    'min-w-0 flex-1',
                    'rounded-card border border-status-info-border bg-status-info/40 p-1' => $this->revenueJournalFieldIsChanged($debitJournalId, 'sub_account_id'),
                ])>
                    <x-ui.option-group
                        :options="$revenueReceiptOptions"
                        :selected="$journalForms[$debitJournalId]['sub_account_id']['value']"
                        wire-set="journalForms.{{ $debitJournalId }}.sub_account_id.value" />
                </div>
                @if ($this->revenueJournalFieldIsChanged($debitJournalId, 'sub_account_id'))
                    <button type="button" wire:click="resetRevenueJournalField({{ $debitJournalId }}, 'sub_account_id')"
                        class="{{ $resetButtonClasses }}"
                        aria-label="{{ __('proposals.review.actions.reset_field') }}">
                        <x-ui.icon name="arrow-path" class="h-4 w-4" />
                    </button>
                @endif
            </div>
            <div class="{{ $extractBadgeClasses }}">
                {{ $this->revenueJournalExtractedDisplay($debitJournalId, 'sub_account_id') }}
            </div>
        </div>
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
