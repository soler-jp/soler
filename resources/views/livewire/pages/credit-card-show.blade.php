<div class="py-8">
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

                    <div class="w-full max-w-md rounded-card border border-dashed border-line bg-surface-muted p-4 lg:w-80">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between lg:flex-col lg:items-stretch">
                            <button type="button"
                                class="inline-flex items-center justify-center rounded-control bg-action-primary px-4 py-2 text-sm font-semibold text-action-primary-fg shadow-card transition hover:opacity-90">
                                {{ __('credit_cards.show.upload') }}
                            </button>
                            <p class="text-xs leading-5 text-content-muted">{{ __('credit_cards.show.upload_hint') }}</p>
                        </div>
                    </div>
                </div>
            </div>

            @if ($statementTabs === [])
                <x-ui.card>
                    <x-ui.card-body class="space-y-2 py-10 text-center">
                        <h2 class="text-lg font-semibold text-content">{{ __('credit_cards.show.empty_title') }}</h2>
                        <p class="text-sm leading-6 text-content-muted">{{ __('credit_cards.show.empty_description') }}</p>
                    </x-ui.card-body>
                </x-ui.card>
            @else
                <div class="space-y-4">
                    <div class="space-y-2">
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.month_tabs') }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($statementTabs as $tab)
                                <button type="button"
                                    wire:click="selectStatement({{ $tab['id'] }})"
                                    @class([
                                        'rounded-control border px-4 py-2 text-left text-sm transition',
                                        'border-transparent bg-action-primary text-action-primary-fg shadow-card' => $activeStatementId === $tab['id'],
                                        'border-line bg-surface text-content hover:bg-surface-muted' => $activeStatementId !== $tab['id'],
                                    ])>
                                    <span class="block font-semibold">{{ $tab['label'] }}</span>
                                    <span class="mt-1 block text-xs opacity-80">{{ __('credit_cards.show.tab_summary', ['status' => $tab['status_label'], 'count' => $tab['unreviewed_count']]) }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    @if ($summary !== null)
                        <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <div class="rounded-card border border-line bg-surface px-4 py-3">
                                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.summary.period') }}</dt>
                                <dd class="mt-2 text-sm font-semibold text-content">{{ $summary['period'] }}</dd>
                            </div>
                            <div class="rounded-card border border-line bg-surface px-4 py-3">
                                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.summary.total_amount') }}</dt>
                                <dd class="mt-2 text-sm font-semibold text-content">{{ $summary['total_amount'] }}</dd>
                            </div>
                            <div class="rounded-card border border-line bg-surface px-4 py-3">
                                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.summary.unreviewed_count') }}</dt>
                                <dd class="mt-2 text-sm font-semibold text-content">{{ __('credit_cards.show.summary.count_format', ['count' => number_format($summary['unreviewed_count'])]) }}</dd>
                            </div>
                            <div class="rounded-card border border-line bg-surface px-4 py-3">
                                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.summary.imported_at') }}</dt>
                                <dd class="mt-2 text-sm font-semibold text-content">{{ $summary['imported_at'] }}</dd>
                            </div>
                            <div class="rounded-card border border-line bg-surface px-4 py-3">
                                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.summary.billed_on') }}</dt>
                                <dd class="mt-2 text-sm font-semibold text-content">{{ $summary['billed_on'] }}</dd>
                            </div>
                            <div class="rounded-card border border-line bg-surface px-4 py-3">
                                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.summary.paid_on') }}</dt>
                                <dd class="mt-2 text-sm font-semibold text-content">{{ $summary['paid_on'] }}</dd>
                            </div>
                            <div class="rounded-card border border-line bg-surface px-4 py-3">
                                <dt class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">{{ __('credit_cards.show.summary.line_count') }}</dt>
                                <dd class="mt-2 text-sm font-semibold text-content">{{ __('credit_cards.show.summary.count_format', ['count' => number_format($summary['line_count'])]) }}</dd>
                            </div>
                        </dl>
                    @endif

                    <x-ui.card>
                        <x-ui.card-body class="overflow-hidden p-0">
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
                        </x-ui.card-body>
                    </x-ui.card>
                </div>
            @endif
        </div>
    </div>
</div>
