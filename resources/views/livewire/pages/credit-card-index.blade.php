<div class="py-8">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="space-y-6">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div class="space-y-2">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-content-muted">{{ __('navigation.section_other') }}</p>
                    <div class="space-y-2">
                        <h1 class="text-3xl font-semibold tracking-tight text-content">{{ __('credit_cards.title') }}</h1>
                        <p class="max-w-3xl text-sm leading-6 text-content-muted">{{ __('credit_cards.description') }}</p>
                    </div>
                </div>

                @if ($selectedCreditCard !== null)
                    <div
                        class="flex justify-end"
                        x-data="{
                            isDragging: false,
                            handleDrop(event) {
                                this.isDragging = false;

                                const [file] = Array.from(event.dataTransfer?.files ?? []);

                                if (!file) {
                                    return;
                                }

                                $wire.upload('uploadFile', file);
                            },
                        }"
                        x-on:dragenter.prevent="isDragging = true"
                        x-on:dragover.prevent="isDragging = true"
                        x-on:dragleave.prevent="isDragging = false"
                        x-on:drop.prevent="handleDrop($event)">
                        <div
                            @class([
                                'w-full max-w-md rounded-card border border-dashed p-4 transition lg:w-80',
                                'border-line bg-surface-muted' => ! $errors->has('uploadFile'),
                                'border-status-danger-border bg-status-danger text-status-danger-fg' => $errors->has('uploadFile'),
                            ])
                        >
                            <div class="flex flex-col gap-3">
                                <div class="flex justify-center">
                                    <label
                                        @class([
                                            'inline-flex cursor-pointer items-center justify-center rounded-control px-4 py-2 text-sm font-semibold shadow-card transition',
                                            'bg-action-primary text-action-primary-fg hover:opacity-90' => ! $errors->has('uploadFile'),
                                            'bg-action-danger text-action-danger-fg hover:opacity-90' => $errors->has('uploadFile'),
                                        ])
                                    >
                                        <input type="file" class="sr-only" wire:model="uploadFile" accept=".csv,text/csv,.txt">
                                        {{ __('credit_cards.show.upload') }}
                                    </label>
                                </div>
                                <div class="space-y-2">
                                    <p class="text-xs leading-5 text-content-muted" x-show="!isDragging">{{ __('credit_cards.show.upload_hint') }}</p>
                                    <p class="text-xs leading-5 text-content" x-show="isDragging">{{ __('credit_cards.show.drop_hint') }}</p>
                                    @error('uploadFile')
                                        <p class="text-xs leading-5">{{ $message }}</p>
                                    @enderror
                                    <p wire:loading wire:target="uploadFile" class="text-xs leading-5 text-content-muted">{{ __('credit_cards.show.uploading') }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            @if ($cards === [])
                <x-ui.card>
                    <x-ui.card-body class="space-y-4 py-10 text-center">
                        <div class="space-y-2">
                            <h2 class="text-lg font-semibold text-content">{{ __('credit_cards.index.empty_title') }}</h2>
                            <p class="text-sm leading-6 text-content-muted">{{ __('credit_cards.index.empty_description') }}</p>
                        </div>

                        <div>
                            <a href="{{ route('payment-locations.index') }}"
                                class="inline-flex items-center rounded-control bg-action-primary px-4 py-2 text-sm font-semibold text-action-primary-fg shadow-card transition hover:opacity-90">
                                {{ __('credit_cards.index.empty_action') }}
                            </a>
                        </div>
                    </x-ui.card-body>
                </x-ui.card>
            @else
                <div class="space-y-0">
                    <div class="overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                        <x-ui.tab-list variant="connected">
                            @foreach ($cards as $card)
                                <x-ui.tab
                                    variant="connected"
                                    wire:click="selectCreditCard({{ $card['id'] }})"
                                    :active="$selectedCreditCard?->id === $card['id']"
                                >
                                    {{ $card['name'] }}
                                </x-ui.tab>
                            @endforeach
                        </x-ui.tab-list>
                    </div>

                    <x-ui.tab-panel variant="connected">
                        @if ($selectedCreditCard !== null)
                            <livewire:pages.credit-card-show :credit-card="$selectedCreditCard" :preferred-statement-id="$preferredStatementId" :key="'credit-card-show-'.$selectedCreditCard->id.'-'.$detailVersion" />
                        @endif
                    </x-ui.tab-panel>
                </div>
            @endif
        </div>
    </div>

    <div wire:show="showImportConfirmModal" x-transition.duration.200ms class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0">
        <div class="fixed inset-0 bg-slate-900/50" wire:click="closeImportConfirmModal"></div>

        <div class="relative mx-auto mb-6 w-full max-w-2xl overflow-hidden rounded-card border border-line bg-surface shadow-popover">
            <div class="border-b border-line px-6 py-4">
                <h2 class="text-lg font-semibold text-content">{{ __('credit_cards.show.confirm.title') }}</h2>
                <p class="mt-1 text-sm text-content-muted">{{ __('credit_cards.show.confirm.description') }}</p>
            </div>

            <div class="space-y-5 px-6 py-5">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <div class="rounded-card border border-line bg-surface-muted px-4 py-3">
                        <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.confirm.month') }}</dt>
                        <dd class="mt-2 text-sm font-semibold text-content">{{ $importPreview['month_label'] }}</dd>
                    </div>
                    <div class="rounded-card border border-line bg-surface-muted px-4 py-3">
                        <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.confirm.parser') }}</dt>
                        <dd class="mt-2 text-sm font-semibold text-content">{{ $importPreview['parser_label'] }}</dd>
                    </div>
                    <div class="rounded-card border border-line bg-surface-muted px-4 py-3">
                        <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.confirm.line_count') }}</dt>
                        <dd class="mt-2 text-sm font-semibold text-content">{{ __('credit_cards.show.summary.count_format', ['count' => number_format($importPreview['line_count'])]) }}</dd>
                    </div>
                    <div class="rounded-card border border-line bg-surface-muted px-4 py-3">
                        <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.confirm.total_amount') }}</dt>
                        <dd class="mt-2 text-sm font-semibold text-content">{{ $importPreview['total_amount'] ?? '-' }}</dd>
                    </div>
                </dl>

                @if ($importPreview['is_reimport'])
                    <p class="rounded-card border border-status-warning-border bg-status-warning px-4 py-3 text-sm text-status-warning-fg">
                        {{ __('credit_cards.show.confirm.reimport_message', ['month' => $importPreview['month_label'], 'count' => number_format($importPreview['replacement_line_count'])]) }}
                    </p>
                @else
                    <p class="rounded-card border border-status-info-border bg-status-info px-4 py-3 text-sm text-status-info-fg">
                        {{ __('credit_cards.show.confirm.first_import_message', ['month' => $importPreview['month_label']]) }}
                    </p>
                @endif
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-line bg-surface-muted px-6 py-4 sm:flex-row sm:justify-end">
                <button type="button" wire:click="closeImportConfirmModal"
                    class="inline-flex items-center justify-center rounded-control border border-line bg-surface px-4 py-2 text-sm font-semibold text-content transition hover:bg-surface-muted">
                    {{ __('credit_cards.show.confirm.cancel') }}
                </button>
                <button type="button" wire:click="confirmImport"
                    class="inline-flex items-center justify-center rounded-control bg-action-primary px-4 py-2 text-sm font-semibold text-action-primary-fg shadow-card transition hover:opacity-90">
                    <span wire:loading.remove wire:target="confirmImport">{{ __('credit_cards.show.confirm.submit') }}</span>
                    <span wire:loading wire:target="confirmImport">{{ __('credit_cards.show.confirm.submitting') }}</span>
                </button>
            </div>
        </div>
    </div>
</div>
