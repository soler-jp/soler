@php
    $debitJournalId = $standardSimpleReviewContext['debit_journal_id'];
    $creditJournalId = $standardSimpleReviewContext['credit_journal_id'];
    $changedBadgeClasses = 'inline-flex items-center rounded-badge border border-status-info-border bg-status-info px-2 py-0.5 text-[10px] font-semibold text-status-info-fg';
    $extractBadgeClasses = 'inline-flex items-center rounded-badge border border-line bg-surface-muted px-2 py-0.5 text-[10px] text-content-muted';
    $resetButtonClasses = 'inline-flex h-7 w-7 items-center justify-center rounded-control border border-line bg-surface text-content-muted transition hover:bg-surface-muted hover:text-content';
    $changedInputClasses = 'border-status-info-border bg-status-info/40';
    $numberInputClasses = '[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none';
    $expenseReviewButtons = $expenseReviewSubAccountOptions;
@endphp

<tr @class([
    'border-b border-line',
    'bg-surface-muted/40' => $isFinalized,
])>
    <td class="whitespace-nowrap px-4 py-4">
        @include('livewire.pages.proposal-review.partials.category-segment', [
            'lineOrder' => $proposal->line_order,
            'options' => $standardProposalCategoryOptions,
            'selected' => $selectedProposalCategory,
            'wireSet' => 'selectedProposalCategory',
            'readonly' => false,
        ])
    </td>

    <td class="px-4 py-4">
        <div class="min-w-[10.5rem] space-y-1">
            <div class="flex items-center justify-between gap-2">
                <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.date') }}</span>
                @if ($this->reviewTransactionFieldIsChanged('date'))
                    <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <x-ui.input type="date" wire:model.live="transactionForm.date.value"
                    @class(['w-[10.5rem]', $changedInputClasses => $this->reviewTransactionFieldIsChanged('date')]) />
                @if ($this->reviewTransactionFieldIsChanged('date'))
                    <button type="button" wire:click="resetReviewTransactionField('date')"
                        class="{{ $resetButtonClasses }}"
                        aria-label="{{ __('proposals.review.actions.reset_field') }}">
                        <x-ui.icon name="arrow-path" class="h-4 w-4" />
                    </button>
                @endif
            </div>
            <div class="{{ $extractBadgeClasses }}">
                {{ $this->reviewTransactionExtractedDisplay('date') }}
            </div>
        </div>
    </td>

    <td class="px-4 py-4">
        <div class="space-y-1 min-w-[14rem]">
            <div class="flex items-center justify-between gap-2">
                <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.description') }}</span>
                @if ($this->reviewTransactionFieldIsChanged('description'))
                    <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <x-ui.input type="text" wire:model.live.debounce.250ms="transactionForm.description.value"
                    @class([$changedInputClasses => $this->reviewTransactionFieldIsChanged('description')]) />
                @if ($this->reviewTransactionFieldIsChanged('description'))
                    <button type="button" wire:click="resetReviewTransactionField('description')"
                        class="{{ $resetButtonClasses }}"
                        aria-label="{{ __('proposals.review.actions.reset_field') }}">
                        <x-ui.icon name="arrow-path" class="h-4 w-4" />
                    </button>
                @endif
            </div>
            <div class="{{ $extractBadgeClasses }}">
                {{ $this->reviewTransactionExtractedDisplay('description') }}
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
                        @if ($this->reviewTransactionFieldIsChanged('counterparty_id'))
                            <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                        @endif
                    </div>
                    <div class="flex items-start gap-2">
                        <select wire:model.change="transactionForm.counterparty_id.value"
                            @class([$inputClasses, $changedInputClasses => $this->reviewTransactionFieldIsChanged('counterparty_id')])>
                            <option value="">{{ __('proposals.review.labels.no_counterparty') }}</option>
                            @foreach ($counterpartyOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                        @if ($this->reviewTransactionFieldIsChanged('counterparty_id'))
                            <button type="button" wire:click="resetReviewTransactionField('counterparty_id')"
                                class="{{ $resetButtonClasses }}"
                                aria-label="{{ __('proposals.review.actions.reset_field') }}">
                                <x-ui.icon name="arrow-path" class="h-4 w-4" />
                            </button>
                        @endif
                    </div>
                    <div class="{{ $extractBadgeClasses }}">
                        {{ $this->reviewTransactionExtractedDisplay('counterparty_id') }}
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
                                @if ($this->reviewTransactionFieldIsChanged($field))
                                    <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                <x-ui.input type="text" wire:model.live.debounce.250ms="transactionForm.{{ $field }}.value"
                                    @class([$changedInputClasses => $this->reviewTransactionFieldIsChanged($field)]) />
                                @if ($this->reviewTransactionFieldIsChanged($field))
                                    <button type="button" wire:click="resetReviewTransactionField('{{ $field }}')"
                                        class="{{ $resetButtonClasses }}"
                                        aria-label="{{ __('proposals.review.actions.reset_field') }}">
                                        <x-ui.icon name="arrow-path" class="h-4 w-4" />
                                    </button>
                                @endif
                            </div>
                            <div class="{{ $extractBadgeClasses }}">
                                {{ $this->reviewTransactionExtractedDisplay($field) }}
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
                    <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.total_amount') }}</span>
                    @if ($this->reviewJournalFieldIsChanged($debitJournalId, 'amount'))
                        <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.input type="number" min="0" wire:model.live="journalForms.{{ $debitJournalId }}.amount.value"
                        @class(['max-w-[10rem] text-right', $numberInputClasses, $changedInputClasses => $this->reviewJournalFieldIsChanged($debitJournalId, 'amount')]) />
                    @if ($this->reviewJournalFieldIsChanged($debitJournalId, 'amount'))
                        <button type="button" wire:click="resetReviewJournalField({{ $debitJournalId }}, 'amount')"
                            class="{{ $resetButtonClasses }}"
                            aria-label="{{ __('proposals.review.actions.reset_field') }}">
                            <x-ui.icon name="arrow-path" class="h-4 w-4" />
                        </button>
                    @endif
                </div>
                <div class="{{ $extractBadgeClasses }}">
                    {{ $this->reviewJournalExtractedDisplay($debitJournalId, 'amount') }}
                </div>
            </div>

            <div class="space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.tax_type') }}</span>
                    @if ($this->reviewJournalFieldIsChanged($debitJournalId, 'tax_type'))
                        <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.option-group
                        variant="segmented"
                        :options="$standardSimpleTaxOptions"
                        :selected="$journalForms[$debitJournalId]['tax_type']['value']"
                        wire-set="journalForms.{{ $debitJournalId }}.tax_type.value"
                        @class([$changedInputClasses => $this->reviewJournalFieldIsChanged($debitJournalId, 'tax_type')]) />
                    @if ($this->reviewJournalFieldIsChanged($debitJournalId, 'tax_type'))
                        <button type="button" wire:click="resetReviewJournalField({{ $debitJournalId }}, 'tax_type')"
                            class="{{ $resetButtonClasses }}"
                            aria-label="{{ __('proposals.review.actions.reset_field') }}">
                            <x-ui.icon name="arrow-path" class="h-4 w-4" />
                        </button>
                    @endif
                </div>
                <div class="{{ $extractBadgeClasses }}">
                    {{ $this->reviewJournalExtractedDisplay($debitJournalId, 'tax_type') }}
                </div>
            </div>

            @if ($selectedProposalCategory === 'expense')
                <div class="space-y-1">
                    <div class="flex items-start gap-2">
                        <div @class([
                            'min-w-0 flex-1 space-y-2',
                            $changedInputClasses => $this->reviewJournalFieldIsChanged($debitJournalId, 'sub_account_id'),
                        ])>
                            <div class="flex flex-wrap items-center gap-2">
                                @foreach ($expenseReviewButtons['standard'] as $id => $label)
                                    <button type="button"
                                        wire:click="$set('journalForms.{{ $debitJournalId }}.sub_account_id.value', {{ $id }})"
                                        @class([
                                            'rounded-control border px-3 py-1.5 text-sm font-medium transition',
                                            'border-transparent bg-action-primary font-semibold text-action-primary-fg' => (string) ($journalForms[$debitJournalId]['sub_account_id']['value'] ?? '') === (string) $id,
                                            'border-line bg-surface text-content hover:bg-surface-muted' => (string) ($journalForms[$debitJournalId]['sub_account_id']['value'] ?? '') !== (string) $id,
                                        ])>
                                        {{ $label }}
                                    </button>
                                @endforeach

                                @if ($expenseReviewButtons['unclassified'] !== [])
                                    <span class="px-1 text-base text-content-muted" aria-hidden="true">|</span>

                                    @foreach ($expenseReviewButtons['unclassified'] as $id => $label)
                                        <button type="button"
                                            wire:click="$set('journalForms.{{ $debitJournalId }}.sub_account_id.value', {{ $id }})"
                                            @class([
                                                'rounded-control border px-3 py-1.5 text-sm font-medium italic transition',
                                                'border-transparent bg-action-primary font-semibold text-action-primary-fg' => (string) ($journalForms[$debitJournalId]['sub_account_id']['value'] ?? '') === (string) $id,
                                                'border-line bg-surface text-content hover:bg-surface-muted' => (string) ($journalForms[$debitJournalId]['sub_account_id']['value'] ?? '') !== (string) $id,
                                            ])>
                                            {{ $label }}
                                        </button>
                                    @endforeach
                                @endif

                                @if ($expenseReviewButtons['expanded'] !== [])
                                    <button type="button" wire:click="toggleReviewExpenseExpanded"
                                        class="ml-1 text-sm text-link hover:underline">
                                        {{ $showExpandedExpenseReviewAccounts
                                            ? __('transactions.expense_form.actions.show_less')
                                            : __('transactions.expense_form.actions.show_more') }}
                                    </button>
                                @endif
                            </div>

                            @if ($showExpandedExpenseReviewAccounts)
                                <div class="flex flex-wrap items-center gap-2 border-t border-line pt-2">
                                    @foreach ($expenseReviewButtons['expanded'] as $id => $label)
                                        <button type="button"
                                            wire:click="$set('journalForms.{{ $debitJournalId }}.sub_account_id.value', {{ $id }})"
                                            @class([
                                                'rounded-control border px-3 py-1.5 text-sm font-medium transition',
                                                'border-transparent bg-action-primary font-semibold text-action-primary-fg' => (string) ($journalForms[$debitJournalId]['sub_account_id']['value'] ?? '') === (string) $id,
                                                'border-line bg-surface text-content hover:bg-surface-muted' => (string) ($journalForms[$debitJournalId]['sub_account_id']['value'] ?? '') !== (string) $id,
                                            ])>
                                            {{ $label }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                        @if ($this->reviewJournalFieldIsChanged($debitJournalId, 'sub_account_id'))
                            <button type="button" wire:click="resetReviewJournalField({{ $debitJournalId }}, 'sub_account_id')"
                                class="{{ $resetButtonClasses }}"
                                aria-label="{{ __('proposals.review.actions.reset_field') }}">
                                <x-ui.icon name="arrow-path" class="h-4 w-4" />
                            </button>
                        @endif
                    </div>
                    <div class="{{ $extractBadgeClasses }}">
                        {{ $this->reviewJournalExtractedDisplay($debitJournalId, 'sub_account_id') }}
                    </div>
                </div>
            @endif
        </div>
    </td>

    <td class="px-4 py-4">
        <div class="min-w-[18rem] space-y-1">
            <div class="flex items-center justify-between gap-2">
                <span class="{{ $sectionLabelClasses }}">{{ __('proposals.review.labels.payment_source_sub_account_id') }}</span>
                @if ($this->reviewJournalFieldIsChanged($creditJournalId, 'sub_account_id'))
                    <span class="{{ $changedBadgeClasses }}">{{ __('proposals.review.labels.changed') }}</span>
                @endif
            </div>
            <div class="flex items-start gap-2">
                <x-ui.payment-source-selector
                    :accounts="$paymentSourceAccounts"
                    :selected="$journalForms[$creditJournalId]['sub_account_id']['value']"
                    wire-set="journalForms.{{ $creditJournalId }}.sub_account_id.value"
                    @class([$changedInputClasses => $this->reviewJournalFieldIsChanged($creditJournalId, 'sub_account_id')]) />
                @if ($this->reviewJournalFieldIsChanged($creditJournalId, 'sub_account_id'))
                    <button type="button" wire:click="resetReviewJournalField({{ $creditJournalId }}, 'sub_account_id')"
                        class="{{ $resetButtonClasses }}"
                        aria-label="{{ __('proposals.review.actions.reset_field') }}">
                        <x-ui.icon name="arrow-path" class="h-4 w-4" />
                    </button>
                @endif
            </div>
            <div class="{{ $extractBadgeClasses }}">
                {{ $this->reviewJournalExtractedDisplay($creditJournalId, 'sub_account_id') }}
            </div>
        </div>
    </td>

    <td class="px-4 py-4">
        @include('livewire.pages.proposal-review.partials.review-actions')
    </td>
</tr>
