<div>
    <div class="space-y-6">
        @if (! $hasAnyStatements)
            <x-ui.card>
                <x-ui.card-body class="space-y-2 py-10 text-center">
                    <h2 class="text-lg font-semibold text-content">{{ __('credit_cards.show.empty_title') }}</h2>
                    <p class="text-sm leading-6 text-content-muted">{{ __('credit_cards.show.empty_description') }}</p>
                </x-ui.card-body>
            </x-ui.card>
        @else
            <div class="space-y-4">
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

                <div class="space-y-0">
                    <div class="overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                        <x-ui.tab-list variant="connected" class="px-0 pt-0">
                            @foreach ($statementTabs as $tab)
                                @if ($tab['is_available'] && $tab['id'] !== null)
                                    <x-ui.tab
                                        variant="connected"
                                        :active="$activeStatementId === $tab['id']"
                                        wire:click="selectStatement({{ $tab['id'] }})"
                                    >
                                        {{ $tab['label'] }}
                                    </x-ui.tab>
                                @else
                                    <x-ui.tab
                                        variant="connected"
                                        :active="$activeStatementId === $tab['id']"
                                        :disabled="! $tab['is_available']"
                                    >
                                        {{ $tab['label'] }}
                                    </x-ui.tab>
                                @endif
                            @endforeach
                        </x-ui.tab-list>
                    </div>

                    <x-ui.tab-panel variant="connected">
                        <div class="overflow-x-auto">
                            <table class="min-w-full table-auto text-sm">
                                    <thead class="border-b border-line bg-surface-muted text-content">
                                        <tr>
                                            <th class="px-4 py-3 text-left font-semibold">{{ __('credit_cards.show.table.used_on') }}</th>
                                            <th class="px-4 py-3 text-left font-semibold">{{ __('credit_cards.show.table.description') }}</th>
                                            <th class="px-4 py-3 text-right font-semibold">{{ __('credit_cards.show.table.amount') }}</th>
                                            <th class="px-4 py-3 text-left font-semibold">{{ __('credit_cards.show.table.status') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-line">
                                        @forelse ($lines as $line)
                                            <tr wire:key="credit-card-line-{{ $line['key'] }}" class="bg-surface text-content">
                                                <td class="whitespace-nowrap px-4 py-3">{{ $line['used_on'] }}</td>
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
                                                <td colspan="4" class="px-4 py-8 text-center text-sm text-content-muted">
                                                    {{ __('credit_cards.show.no_lines') }}
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                        </div>
                    </x-ui.tab-panel>
                </div>
            </div>
        @endif
    </div>

</div>
