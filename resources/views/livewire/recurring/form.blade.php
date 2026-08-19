@php
    use App\Livewire\Recurring\Form;
    use App\Models\JournalEntry;
@endphp

<div>
    <x-ui.card>
        <x-ui.card-header>
            {{ __('recurring_expense_form.title') }}
        </x-ui.card-header>

        <div class="p-3 space-y-3">
            @if (session()->has('message'))
                <x-ui.alert variant="success">{{ session('message') }}</x-ui.alert>
            @endif

            @if (session()->has('error'))
                <x-ui.alert variant="danger">{{ session('error') }}</x-ui.alert>
            @endif

            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-3">
                @foreach ($templates as $template)
                    @php $isOpen = $selectedTemplateKey === $template['key']; @endphp

                    <div wire:key="tmpl-{{ $template['key'] }}"
                        @class([
                            'rounded-card border transition h-full flex flex-col overflow-hidden',
                            'col-span-full border-action-primary bg-surface shadow-card' => $isOpen,
                            'border-line bg-surface hover:border-line-strong' => ! $isOpen,
                        ])>
                        <button type="button" wire:click="selectTemplate('{{ $template['key'] }}')"
                            @class([
                                'w-full text-left px-3 py-3 flex items-start justify-between gap-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus',
                                'bg-surface-muted' => $isOpen,
                            ])>
                            <span class="flex flex-col gap-1 min-w-0 flex-1">
                                <span class="text-sm font-semibold text-content truncate">{{ $template['name'] }}</span>
                                <span class="text-xs text-content-muted truncate">
                                    {{ __('recurring_expense_form.template_sub', ['account' => $template['account_name']]) }}
                                </span>
                                <span class="flex flex-wrap gap-1 mt-1">
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-control text-[11px] text-content-muted bg-canvas border border-line">
                                        {{ __('recurring_transaction_plans.todo_card.options.interval.'.$template['interval']) }}
                                    </span>
                                    @if ($template['tax_type'] === JournalEntry::TAX_TYPE_EXEMPT)
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-control text-[11px] text-status-warning-fg bg-status-warning border border-status-warning-border">
                                            {{ __('recurring_transaction_plans.todo_card.options.tax_type.exempt') }}
                                            /
                                            {{ __('recurring_transaction_plans.todo_card.options.tax_type.taxable_10') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-control text-[11px] text-status-info-fg bg-status-info border border-status-info-border">
                                            {{ __('recurring_transaction_plans.todo_card.options.tax_type.taxable_10') }}
                                        </span>
                                    @endif
                                </span>
                            </span>
                            <x-ui.icon name="chevron-down"
                                class="w-4 h-4 shrink-0 mt-1 transition-transform text-content-muted {{ $isOpen ? 'rotate-180 text-action-primary' : '' }}" />
                        </button>

                        @if ($isOpen)
                            <div class="border-t border-line">
                                @include('livewire.recurring._expense-form-body', ['showExpensePicker' => false])
                            </div>
                        @endif
                    </div>
                @endforeach

                @php $isOtherOpen = $selectedTemplateKey === Form::OTHER_TEMPLATE_KEY; @endphp

                <div wire:key="tmpl-other"
                    @class([
                        'rounded-card border border-dashed transition h-full flex flex-col overflow-hidden',
                        'col-span-full border-action-primary bg-surface shadow-card' => $isOtherOpen,
                        'border-line bg-surface hover:border-line-strong' => ! $isOtherOpen,
                    ])>
                    <button type="button" wire:click="selectTemplate('{{ Form::OTHER_TEMPLATE_KEY }}')"
                        @class([
                            'w-full text-left px-3 py-3 flex items-start justify-between gap-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus',
                            'bg-surface-muted' => $isOtherOpen,
                        ])>
                        <span class="flex flex-col gap-1 min-w-0 flex-1">
                            <span class="text-sm font-semibold text-content-muted truncate">
                                {{ __('recurring_expense_form.other.title') }}
                            </span>
                            <span class="text-xs text-content-muted">
                                {{ __('recurring_expense_form.other.subtitle') }}
                            </span>
                        </span>
                        <x-ui.icon name="chevron-down"
                            class="w-4 h-4 shrink-0 mt-1 transition-transform text-content-muted {{ $isOtherOpen ? 'rotate-180 text-action-primary' : '' }}" />
                    </button>

                    @if ($isOtherOpen)
                        <div class="border-t border-line">
                            @include('livewire.recurring._expense-form-body', ['showExpensePicker' => true])
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </x-ui.card>
</div>
