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

    @if ($activeProposal === null)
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
        <div class="space-y-2">
            <div class="flex items-center justify-between text-sm text-content-muted">
                <span>{{ __('proposals.workflow.labels.remaining', ['count' => $remainingCount]) }}</span>
                <x-ui.button variant="secondary" wire:click="discardBatch"
                    wire:confirm="{{ __('proposals.workflow.actions.confirm_discard') }}">
                    {{ __('proposals.workflow.actions.discard') }}
                </x-ui.button>
            </div>

                                <livewire:pages.proposal-review
                :proposal="$activeProposal"
                :key="'proposal-review-'.$activeProposal->id"
                                />
        </div>
    @endif
</div>
