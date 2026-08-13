<div
    class="py-8"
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
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="space-y-6">
            <div class="space-y-4">
                <a href="{{ route('credit-cards.index') }}" class="inline-flex items-center text-sm font-medium text-content-muted transition hover:text-content">
                    {{ __('credit_cards.show.back') }}
                </a>

                <div class="flex flex-col gap-4 rounded-card border border-line bg-surface p-5 shadow-card lg:flex-row lg:items-start lg:justify-between">
                    <div class="space-y-2">
                        <h1 class="text-3xl font-semibold tracking-tight text-content">{{ $creditCard->name }}</h1>
                        <div class="flex flex-wrap items-center gap-2 text-sm text-content-muted">
                            <span>{{ $ownershipLabel }}</span>
                            <span aria-hidden="true">•</span>
                            <span>{{ __('credit_cards.show.parser_format', ['parser' => $parserLabel]) }}</span>
                            @if ($creditCard->last_four)
                                <span aria-hidden="true">•</span>
                                <span>****{{ $creditCard->last_four }}</span>
                            @endif
                        </div>
                    </div>

                    <div
                        @class([
                            'w-full max-w-md rounded-card border border-dashed p-4 transition lg:w-80',
                            'border-line bg-surface-muted' => ! $errors->has('uploadFile'),
                            'border-status-danger-border bg-status-danger text-status-danger-fg' => $errors->has('uploadFile'),
                        ])
                    >
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between lg:flex-col lg:items-stretch">
                            <label
                                @class([
                                    'inline-flex cursor-pointer items-center justify-center rounded-control px-4 py-2 text-sm font-semibold shadow-card transition',
                                    'bg-action-primary text-action-primary-fg hover:opacity-90' => ! $errors->has('uploadFile'),
                                    'bg-action-danger text-action-primary-fg hover:opacity-90' => $errors->has('uploadFile'),
                                ])
                            >
                                <input type="file" class="sr-only" wire:model="uploadFile" accept=".csv,text/csv,.txt">
                                {{ __('credit_cards.show.upload') }}
                            </label>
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
            </div>

            @if (! $hasAnyStatements)
                <x-ui.card>
                    <x-ui.card-body class="space-y-2 py-10 text-center">
                        <h2 class="text-lg font-semibold text-content">{{ __('credit_cards.show.empty_title') }}</h2>
                        <p class="text-sm leading-6 text-content-muted">{{ __('credit_cards.show.empty_description') }}</p>
                    </x-ui.card-body>
                </x-ui.card>
            @else
                <div class="space-y-0">
                    <div class="rounded-t-card border border-line bg-surface-muted px-3 py-3 sm:px-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <x-ui.button variant="secondary" class="w-full sm:w-auto" wire:click="selectPreviousYear" :disabled="! $hasPreviousYear">
                                {{ __('credit_cards.show.year_navigation.previous') }}
                            </x-ui.button>
                            <p class="text-center text-sm font-semibold text-content">
                                {{ $activeYearLabel ?? __('credit_cards.show.year_navigation.unknown') }}
                            </p>
                            <x-ui.button variant="secondary" class="w-full sm:w-auto" wire:click="selectNextYear" :disabled="! $hasNextYear">
                                {{ __('credit_cards.show.year_navigation.next') }}
                            </x-ui.button>
                        </div>

                        <div class="mt-3 overflow-x-auto">
                            <x-ui.tab-list variant="connected">
                                @foreach ($statementTabs as $tab)
                                    <button
                                        type="button"
                                        @disabled(! $tab['is_available'])
                                        @if ($tab['is_available'] && $tab['id'] !== null)
                                            wire:click="selectStatement({{ $tab['id'] }})"
                                        @endif
                                        @class([
                                            'inline-flex items-center gap-2 rounded-t-card border px-3 py-2 text-sm font-semibold transition',
                                            'border-line border-b-surface bg-surface text-content -mb-px shadow-card' => $activeStatementId === $tab['id'],
                                            'border-l border-y border-r-0 border-line bg-surface-muted text-content-muted hover:bg-surface hover:text-content last:border-r last:border-line' => $activeStatementId !== $tab['id'],
                                            'cursor-not-allowed bg-surface-muted text-content-muted/50 hover:bg-surface-muted hover:text-content-muted/50' => ! $tab['is_available'],
                                        ])
                                    >
                                        {{ $tab['label'] }}
                                    </button>
                                @endforeach
                            </x-ui.tab-list>
                        </div>
                    </div>

                    <div class="rounded-b-card border-x border-b border-line bg-surface p-4">
                        @if ($summary !== null)
                            <div class="px-1 pb-3">
                                <dl class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                                <div class="flex items-center gap-2 text-content-muted">
                                    <dt>{{ __('credit_cards.show.summary.billed_on') }}</dt>
                                    <dd class="font-medium text-content">{{ $summary['billed_on'] }}</dd>
                                </div>
                                <div class="flex items-center gap-2 text-content-muted">
                                    <dt>{{ __('credit_cards.show.summary.total_amount') }}</dt>
                                    <dd class="font-medium text-content">{{ $summary['total_amount'] }}</dd>
                                </div>
                                <div class="flex items-center gap-2 text-content-muted">
                                    <dt>{{ __('credit_cards.show.summary.line_count') }}</dt>
                                    <dd class="font-medium text-content">{{ __('credit_cards.show.summary.count_format', ['count' => number_format($summary['line_count'])]) }}</dd>
                                </div>
                                <div class="flex items-center gap-2 text-content-muted">
                                    <dt>{{ __('credit_cards.show.summary.imported_at') }}</dt>
                                    <dd class="font-medium text-content">{{ $summary['imported_at'] }}</dd>
                                </div>
                                </dl>
                            </div>
                        @endif

                        <div class="overflow-hidden rounded-card border border-line bg-surface">
                            <div class="overflow-x-auto">
                                <table class="min-w-full table-auto text-sm">
                                    <thead class="border-b border-line bg-surface-muted text-content">
                                        <tr>
                                            <th class="px-4 py-3 text-left font-semibold">{{ __('credit_cards.show.table.used_on') }}</th>
                                            <th class="px-4 py-3 text-left font-semibold">{{ __('credit_cards.show.table.merchant_name') }}</th>
                                            <th class="px-4 py-3 text-left font-semibold">{{ __('credit_cards.show.table.description') }}</th>
                                            <th class="px-4 py-3 text-right font-semibold">{{ __('credit_cards.show.table.amount') }}</th>
                                            <th class="px-4 py-3 text-left font-semibold">{{ __('credit_cards.show.table.status') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-line">
                                        @forelse ($lines as $line)
                                            <tr wire:key="credit-card-line-{{ $line['key'] }}" class="bg-surface text-content">
                                                <td class="whitespace-nowrap px-4 py-3">{{ $line['used_on'] }}</td>
                                                <td class="px-4 py-3">{{ $line['merchant_name'] }}</td>
                                                <td class="px-4 py-3">{{ $line['description'] }}</td>
                                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold">{{ $line['amount'] }}</td>
                                                <td class="whitespace-nowrap px-4 py-3">
                                                    <span class="rounded-badge border border-line bg-surface-muted px-2.5 py-1 text-xs text-content">
                                                        {{ $line['status_label'] }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="5" class="px-4 py-8 text-center text-sm text-content-muted">
                                                    {{ __('credit_cards.show.no_lines') }}
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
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
