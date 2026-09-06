<div class="mx-auto w-full max-w-6xl space-y-6">
    @if ($noticeMessage)
        <p class="text-sm text-content-muted">{{ $noticeMessage }}</p>
    @endif

    <x-ui.card>
        <x-ui.card-header>{{ __('projects.title') }}</x-ui.card-header>

        <div class="space-y-4 p-4">
            <x-ui.input wire:model="name" placeholder="{{ __('projects.fields.name') }}" />

            <div class="space-y-2">
                <span class="text-xs font-medium text-content-muted">{{ __('projects.fields.counterparty') }}</span>
                <div class="flex flex-wrap items-center gap-1.5">
                    @foreach ($defaultCounterparties as $cp)
                        @php $isSelected = (int) $counterpartyId === (int) $cp->id; @endphp
                        <button type="button"
                            wire:click="selectCounterparty({{ $cp->id }})"
                            @class([
                                'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $isSelected,
                                'bg-surface text-content border-line font-medium hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isSelected,
                            ])>
                            @if ($isSelected)
                                <span class="text-brand" aria-hidden="true">✓</span>
                            @endif
                            {{ $cp->name }}
                        </button>
                    @endforeach

                    @if ($payoutCounterparties->isNotEmpty())
                        <button type="button"
                            wire:click="togglePayoutCounterpartiesExpanded"
                            class="px-2.5 py-1 text-xs font-medium rounded-control border border-line bg-surface text-content-muted hover:bg-surface-muted hover:border-content-muted hover:text-content focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1">
                            {{ $showPayoutCounterparties ? __('projects.counterparty.hide_payout') : __('projects.counterparty.show_payout') }}
                        </button>

                        @if ($showPayoutCounterparties)
                            @foreach ($payoutCounterparties as $cp)
                                @php $isSelected = (int) $counterpartyId === (int) $cp->id; @endphp
                                <button type="button"
                                    wire:click="selectCounterparty({{ $cp->id }})"
                                    @class([
                                        'inline-flex items-center gap-1 px-2.5 py-1 text-xs rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-1',
                                        'bg-surface-selected border-brand text-content font-semibold hover:bg-surface-muted' => $isSelected,
                                        'bg-surface text-content border-line font-medium hover:bg-surface-muted hover:border-content-muted hover:shadow-sm' => ! $isSelected,
                                    ])>
                                    @if ($isSelected)
                                        <span class="text-brand" aria-hidden="true">✓</span>
                                    @endif
                                    {{ $cp->name }}
                                </button>
                            @endforeach
                        @endif
                    @endif
                </div>
                @error('counterpartyId')
                    <p class="text-xs text-status-danger-fg">{{ $message }}</p>
                @enderror
            </div>

            <x-ui.input wire:model="notes" placeholder="{{ __('projects.fields.notes') }}" />

            <div class="flex gap-2">
                <x-ui.button wire:click="save">
                    {{ $editingId ? __('projects.actions.update') : __('projects.actions.create') }}
                </x-ui.button>
                @if ($editingId)
                    <x-ui.button variant="secondary" wire:click="cancel">{{ __('projects.actions.cancel') }}</x-ui.button>
                @endif
            </div>
        </div>
    </x-ui.card>

    <x-ui.card>
        <div class="divide-y divide-line">
            @forelse ($projects as $project)
                <div wire:key="project-{{ $project->id }}" class="flex items-center justify-between p-4">
                    <div>
                        <p class="text-sm font-semibold text-content">{{ $project->name }}</p>
                        <p class="text-xs text-content-muted">{{ $project->counterparty->name }}</p>
                    </div>
                    <div class="flex gap-2">
                        <x-ui.button variant="secondary" wire:click="edit({{ $project->id }})">{{ __('projects.actions.edit') }}</x-ui.button>
                        <x-ui.button variant="danger" wire:click="delete({{ $project->id }})">{{ __('projects.actions.delete') }}</x-ui.button>
                    </div>
                </div>
            @empty
                <p class="p-4 text-sm text-content-muted">{{ __('projects.empty') }}</p>
            @endforelse
        </div>
    </x-ui.card>
</div>
