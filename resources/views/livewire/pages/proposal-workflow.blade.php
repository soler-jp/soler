<div class="space-y-6 p-4">
    <header class="space-y-1">
        <h1 class="text-xl font-semibold text-content">{{ __('proposals.workflow.heading') }}</h1>
        <p class="text-sm text-content-muted">{{ __('proposals.workflow.description') }}</p>
    </header>

    @if ($errorMessage)
        <x-ui.card class="border-status-danger-border bg-status-danger">
            <x-ui.card-body class="text-sm text-status-danger-fg">
                {{ $errorMessage }}
            </x-ui.card-body>
        </x-ui.card>
    @endif

    @if ($flashMessage)
        <x-ui.card class="border-status-success-border bg-status-success">
            <x-ui.card-body class="text-sm text-status-success-fg">
                {{ $flashMessage }}
            </x-ui.card-body>
        </x-ui.card>
    @endif

    @if ($activeBatch === null)
        <x-ui.card>
            <x-ui.card-body class="space-y-3">
                <h2 class="text-base font-semibold text-content">{{ __('proposals.workflow.sections.intake') }}</h2>
                @if ($currentFiscalYear)
                    <p class="text-xs text-content-muted">
                        {{ __('proposals.workflow.labels.target_year', ['year' => $currentFiscalYear->year]) }}
                    </p>
                @endif
                <p class="text-xs text-content-muted">{{ __('proposals.workflow.labels.paste_hint') }}</p>
                <textarea
                    wire:model="jsonInput"
                    rows="14"
                    class="block w-full rounded-control border border-line bg-surface px-3 py-2 font-mono text-xs text-content"
                    placeholder='{"format":"soler-journal-proposal","version":1, ...}'
                ></textarea>
                <div class="flex justify-end">
                    <x-ui.button wire:click="submitJson">
                        {{ __('proposals.workflow.actions.submit') }}
                    </x-ui.button>
                </div>
            </x-ui.card-body>
        </x-ui.card>
    @else
        <div class="space-y-3">
            <div class="flex items-center justify-between text-sm text-content-muted">
                <span>{{ __('proposals.workflow.labels.remaining', ['count' => $remainingCount]) }}</span>
                <x-ui.button variant="secondary" wire:click="discardBatch"
                    wire:confirm="{{ __('proposals.workflow.actions.confirm_discard') }}">
                    {{ __('proposals.workflow.actions.discard') }}
                </x-ui.button>
            </div>

            <x-ui.card>
                <x-ui.card-body class="p-0">
                    <div class="overflow-x-auto">
                        <table class="min-w-full table-auto text-sm">
                            <thead class="bg-surface-muted/70">
                                <tr class="border-b border-line text-left text-xs font-semibold uppercase tracking-[0.08em] text-content-muted">
                                    <th class="w-px whitespace-nowrap px-4 py-3">{{ __('proposals.workflow.table.type') }}</th>
                                    <th class="w-32 px-4 py-3">{{ __('proposals.workflow.table.date') }}</th>
                                    <th class="w-64 px-4 py-3">{{ __('proposals.workflow.table.description') }}</th>
                                    <th class="w-[24rem] px-4 py-3">{{ __('proposals.workflow.table.counterparty') }}</th>
                                    <th class="w-[18rem] px-4 py-3">{{ __('proposals.workflow.table.journals') }}</th>
                                    <th class="w-[20rem] px-4 py-3">{{ __('proposals.workflow.table.receipt') }}</th>
                                    <th class="w-48 px-4 py-3">{{ __('proposals.workflow.table.actions') }}</th>
                                </tr>
                            </thead>
                            @foreach ($batchProposals as $proposal)
                                <livewire:pages.proposal-review
                                    :proposal="$proposal"
                                    :key="'proposal-review-'.$proposal->id"
                                />
                            @endforeach
                        </table>
                    </div>
                </x-ui.card-body>
            </x-ui.card>
        </div>
    @endif
</div>
