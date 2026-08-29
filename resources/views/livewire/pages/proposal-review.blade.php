@php
    $badgeClasses = 'rounded-control border border-line px-1.5 py-0.5 text-[10px] leading-none text-content-muted';
    $labelClasses = 'flex items-center gap-1 text-xs text-content';
    $checkboxClasses = 'inline-flex items-center gap-1 text-[11px] text-content-muted';
    $inputClasses = 'rounded-control border border-line bg-surface px-2 py-1 text-xs text-content disabled:bg-surface-muted disabled:text-content-muted';
@endphp

<div class="space-y-4">
    <header class="flex flex-wrap items-baseline gap-3">
        <p class="text-xs text-content-muted">
            {{ __('proposals.review.batch_label', ['id' => $proposal->proposal_batch_id]) }}
        </p>
        <h2 class="text-base font-semibold text-content">
            {{ __('proposals.review.heading') }}
            <span class="ml-1 text-xs text-content-muted">
                {{ __('proposals.review.proposal_label', ['line' => $proposal->line_order]) }}
            </span>
        </h2>
        <span class="text-xs text-content-muted">
            {{ __('proposals.review.status_label') }}: {{ __('proposals.review.statuses.'.$proposal->status) }}
        </span>
    </header>

    @if ($errorMessage)
        <x-ui.card class="border-status-danger-border bg-status-danger">
            <x-ui.card-body class="text-sm text-status-danger-fg">{{ $errorMessage }}</x-ui.card-body>
        </x-ui.card>
    @endif

    @if ($flashMessage)
        <x-ui.card class="border-status-success-border bg-status-success">
            <x-ui.card-body class="text-sm text-status-success-fg">{{ $flashMessage }}</x-ui.card-body>
        </x-ui.card>
    @endif

    @if ($isFinalized)
        <x-ui.card class="border-status-info-border bg-status-info">
            <x-ui.card-body class="text-sm text-status-info-fg">
                {{ __('proposals.review.messages.already_finalized') }}
            </x-ui.card-body>
        </x-ui.card>
    @endif

    <x-ui.card>
        <x-ui.card-body class="space-y-3">
            <h3 class="text-sm font-semibold text-content">{{ __('proposals.review.sections.transaction') }}</h3>

            <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
                <div class="flex flex-col gap-1">
                    <div class="{{ $labelClasses }}">
                        <span>{{ __('proposals.review.labels.date') }}</span>
                        <span class="{{ $badgeClasses }}">{{ __('proposals.review.source_badges.'.$reviewView['date']['source']) }}</span>
                    </div>
                    <label class="{{ $checkboxClasses }}">
                        <input type="checkbox" wire:model.live="transactionForm.date.is_overridden" class="rounded border-line" />
                        {{ __('proposals.review.labels.override_toggle') }}
                    </label>
                    <input type="date" wire:model="transactionForm.date.value"
                        @if(! $transactionForm['date']['is_overridden']) disabled @endif
                        class="{{ $inputClasses }} w-36" />
                </div>

                <div class="flex flex-col gap-1 min-w-[16rem]">
                    <div class="{{ $labelClasses }}">
                        <span>{{ __('proposals.review.labels.description') }}</span>
                        <span class="{{ $badgeClasses }}">{{ __('proposals.review.source_badges.'.$reviewView['description']['source']) }}</span>
                    </div>
                    <label class="{{ $checkboxClasses }}">
                        <input type="checkbox" wire:model.live="transactionForm.description.is_overridden" class="rounded border-line" />
                        {{ __('proposals.review.labels.override_toggle') }}
                    </label>
                    <input type="text" wire:model="transactionForm.description.value"
                        @if(! $transactionForm['description']['is_overridden']) disabled @endif
                        class="{{ $inputClasses }} w-full" />
                </div>
            </div>

            <div class="border-t border-line pt-3">
                <p class="mb-2 text-xs font-semibold text-content-muted">{{ __('proposals.review.sections.counterparty') }}</p>

                <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
                    <div class="flex flex-col gap-1 min-w-[16rem]">
                        <div class="{{ $labelClasses }}">
                            <span>{{ __('proposals.review.labels.counterparty_id') }}</span>
                            <span class="{{ $badgeClasses }}">{{ __('proposals.review.source_badges.'.$reviewView['counterparty']['id']['source']) }}</span>
                        </div>
                        <label class="{{ $checkboxClasses }}">
                            <input type="checkbox" wire:model.live="transactionForm.counterparty_id.is_overridden" class="rounded border-line" />
                            {{ __('proposals.review.labels.override_toggle') }}
                        </label>
                        <select wire:model="transactionForm.counterparty_id.value"
                            @if(! $transactionForm['counterparty_id']['is_overridden']) disabled @endif
                            class="{{ $inputClasses }} w-full">
                            <option value="">{{ __('proposals.review.labels.no_counterparty') }}</option>
                            @foreach ($counterpartyOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>

                    @foreach (['counterparty_name' => 'w-40', 'counterparty_formal_name' => 'w-52', 'counterparty_invoice_number' => 'w-40'] as $field => $widthClass)
                        <div class="flex flex-col gap-1">
                            <div class="{{ $labelClasses }}">
                                <span>{{ __('proposals.review.labels.'.$field) }}</span>
                                <span class="{{ $badgeClasses }}">{{ __('proposals.review.source_badges.'.$reviewView['counterparty'][str_replace('counterparty_', '', $field)]['source']) }}</span>
                            </div>
                            <label class="{{ $checkboxClasses }}">
                                <input type="checkbox" wire:model.live="transactionForm.{{ $field }}.is_overridden" class="rounded border-line" />
                                {{ __('proposals.review.labels.override_toggle') }}
                            </label>
                            <input type="text" wire:model="transactionForm.{{ $field }}.value"
                                @if(! $transactionForm[$field]['is_overridden']) disabled @endif
                                class="{{ $inputClasses }} {{ $widthClass }}" />
                        </div>
                    @endforeach

                    <div class="flex flex-col gap-1">
                        <div class="{{ $labelClasses }}">
                            <span>{{ __('proposals.review.labels.counterparty_invoice_status') }}</span>
                            <span class="{{ $badgeClasses }}">{{ __('proposals.review.source_badges.'.$reviewView['counterparty']['invoice_status']['source']) }}</span>
                        </div>
                        <label class="{{ $checkboxClasses }}">
                            <input type="checkbox" wire:model.live="transactionForm.counterparty_invoice_status.is_overridden" class="rounded border-line" />
                            {{ __('proposals.review.labels.override_toggle') }}
                        </label>
                        <select wire:model="transactionForm.counterparty_invoice_status.value"
                            @if(! $transactionForm['counterparty_invoice_status']['is_overridden']) disabled @endif
                            class="{{ $inputClasses }} w-32">
                            <option value="">{{ __('proposals.review.labels.not_specified') }}</option>
                            @foreach ($invoiceStatusOptions as $status)
                                <option value="{{ $status }}">{{ __('proposals.review.invoice_status_options.'.$status) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-1">
                <x-ui.button wire:click="saveTransactionOverrides" :disabled="$isFinalized">
                    {{ __('proposals.review.actions.save_transaction') }}
                </x-ui.button>
            </div>
        </x-ui.card-body>
    </x-ui.card>

    <x-ui.card>
        <x-ui.card-body class="space-y-3">
            <h3 class="text-sm font-semibold text-content">{{ __('proposals.review.sections.journals') }}</h3>

            @foreach ($reviewView['journal_proposals'] as $journal)
                @php $jid = $journal['id']; @endphp
                <div class="flex flex-wrap items-end gap-x-3 gap-y-2 rounded-card border border-line p-3">
                    <div class="flex flex-col gap-1">
                        <div class="{{ $labelClasses }}">
                            <span>{{ __('proposals.review.labels.side') }}</span>
                            <span class="{{ $badgeClasses }}">{{ __('proposals.review.source_badges.'.$journal['side']['source']) }}</span>
                        </div>
                        <label class="{{ $checkboxClasses }}">
                            <input type="checkbox" wire:model.live="journalForms.{{ $jid }}.side.is_overridden" class="rounded border-line" />
                            {{ __('proposals.review.labels.override_toggle') }}
                        </label>
                        <select wire:model="journalForms.{{ $jid }}.side.value"
                            @if(! $journalForms[$jid]['side']['is_overridden']) disabled @endif
                            class="{{ $inputClasses }} w-20">
                            @foreach ($sideOptions as $side)
                                <option value="{{ $side }}">{{ __('proposals.review.side_options.'.$side) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex flex-col gap-1">
                        <div class="{{ $labelClasses }}">
                            <span>{{ __('proposals.review.labels.sub_account_id') }}</span>
                            <span class="{{ $badgeClasses }}">{{ __('proposals.review.source_badges.'.$journal['sub_account']['source']) }}</span>
                        </div>
                        <label class="{{ $checkboxClasses }}">
                            <input type="checkbox" wire:model.live="journalForms.{{ $jid }}.sub_account_id.is_overridden" class="rounded border-line" />
                            {{ __('proposals.review.labels.override_toggle') }}
                        </label>
                        <select wire:model="journalForms.{{ $jid }}.sub_account_id.value"
                            @if(! $journalForms[$jid]['sub_account_id']['is_overridden']) disabled @endif
                            class="{{ $inputClasses }} w-52">
                            <option value="">{{ __('proposals.review.labels.not_specified') }}</option>
                            @foreach ($subAccountOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex flex-col gap-1">
                        <div class="{{ $labelClasses }}">
                            <span>{{ __('proposals.review.labels.tax_type') }}</span>
                            <span class="{{ $badgeClasses }}">{{ __('proposals.review.source_badges.'.$journal['tax_type']['source']) }}</span>
                        </div>
                        <label class="{{ $checkboxClasses }}">
                            <input type="checkbox" wire:model.live="journalForms.{{ $jid }}.tax_type.is_overridden" class="rounded border-line" />
                            {{ __('proposals.review.labels.override_toggle') }}
                        </label>
                        <select wire:model="journalForms.{{ $jid }}.tax_type.value"
                            @if(! $journalForms[$jid]['tax_type']['is_overridden']) disabled @endif
                            class="{{ $inputClasses }} w-40">
                            <option value="">{{ __('proposals.review.labels.not_specified') }}</option>
                            @foreach ($taxTypeOptions as $type)
                                <option value="{{ $type }}">{{ __('transactions.journal_form.tax_type_labels.'.$type) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex flex-col gap-1">
                        <div class="{{ $labelClasses }}">
                            <span>{{ __('proposals.review.labels.amount') }}</span>
                            <span class="{{ $badgeClasses }}">{{ __('proposals.review.source_badges.'.$journal['amount']['source']) }}</span>
                        </div>
                        <label class="{{ $checkboxClasses }}">
                            <input type="checkbox" wire:model.live="journalForms.{{ $jid }}.amount.is_overridden" class="rounded border-line" />
                            {{ __('proposals.review.labels.override_toggle') }}
                        </label>
                        <input type="number" min="0" wire:model="journalForms.{{ $jid }}.amount.value"
                            @if(! $journalForms[$jid]['amount']['is_overridden']) disabled @endif
                            class="{{ $inputClasses }} w-28 text-right" />
                    </div>

                    <div class="ml-auto self-end">
                        <x-ui.button wire:click="saveJournalOverrides({{ $jid }})" :disabled="$isFinalized">
                            {{ __('proposals.review.actions.save_journal') }}
                        </x-ui.button>
                    </div>
                </div>
            @endforeach
        </x-ui.card-body>
    </x-ui.card>

    <div class="flex flex-col gap-3 sm:flex-row sm:justify-end">
        <x-ui.button variant="secondary" wire:click="reject" :disabled="$isFinalized"
            wire:confirm="{{ __('proposals.review.actions.reject') }}?">
            {{ __('proposals.review.actions.reject') }}
        </x-ui.button>
        <x-ui.button wire:click="approve" :disabled="$isFinalized"
            wire:confirm="{{ __('proposals.review.actions.approve') }}?">
            {{ __('proposals.review.actions.approve') }}
        </x-ui.button>
    </div>
</div>
