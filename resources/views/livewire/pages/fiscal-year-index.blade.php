<x-ui.page>
    <div class="space-y-6">
        @if ($closingWorkspaceFiscalYear)
            <x-ui.card>
                <x-ui.card-header>
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="space-y-1">
                            <p class="text-base font-bold text-content">
                                {{ __('fiscal_years.summary.heading', ['year' => $closingWorkspaceFiscalYear->year]) }}
                            </p>
                            <p class="text-sm font-normal text-content-muted">
                                {{ __('fiscal_years.summary.description') }}
                            </p>
                        </div>
                        <x-ui.button type="button" variant="secondary" wire:click="closeClosingWorkspace">
                            {{ __('fiscal_years.summary.hide_button') }}
                        </x-ui.button>
                    </div>
                </x-ui.card-header>

                <x-ui.card-body class="space-y-4">
                    <livewire:fiscal-year-closing.planned-transactions-section :fiscal-year-id="$closingWorkspaceFiscalYear->id" />
                    <livewire:fiscal-year-closing.inventory-closing-section :fiscal-year-id="$closingWorkspaceFiscalYear->id" />
                    <livewire:fiscal-year-closing.depreciation-section :fiscal-year-id="$closingWorkspaceFiscalYear->id" />
                </x-ui.card-body>
            </x-ui.card>
        @endif

        <x-ui.card>
            <x-ui.card-body class="space-y-4">
                @if ($noticeMessage)
                    <x-ui.alert variant="success">{{ $noticeMessage }}</x-ui.alert>
                @endif

                @if ($errorMessage)
                    <x-ui.alert variant="danger">{{ $errorMessage }}</x-ui.alert>
                @endif

                <x-ui.table>
                    <thead class="bg-surface-muted">
                        <tr>
                            <x-ui.table.th class="w-14"></x-ui.table.th>
                            <x-ui.table.th>{{ __('fiscal_years.table.year') }}</x-ui.table.th>
                            <x-ui.table.th>{{ __('fiscal_years.table.tax_setting') }}</x-ui.table.th>
                            <x-ui.table.th class="w-[24rem]"></x-ui.table.th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($fiscalYears as $fiscalYear)
                            @php
                                $isCurrent = $currentFiscalYearId === $fiscalYear['id'];
                            @endphp
                            <tr
                                wire:key="fiscal-year-{{ $fiscalYear['id'] }}"
                                @class([
                                    'bg-surface' => ! $isCurrent,
                                    'bg-surface-selected' => $isCurrent,
                                ])
                            >
                                <x-ui.table.td align="center" class="w-14">
                                    @if ($fiscalYear['is_closed'])
                                        <x-ui.icon name="lock-closed" class="mx-auto h-4 w-4 text-content-muted" />
                                    @endif
                                </x-ui.table.td>
                                <x-ui.table.td>
                                    <span class="text-base font-semibold">{{ $fiscalYear['year'] }}年度</span>
                                </x-ui.table.td>
                                <x-ui.table.td>
                                    {{ $fiscalYear['is_taxable'] ? __('fiscal_years.table.taxable') : __('fiscal_years.table.tax_exempt') }}
                                </x-ui.table.td>
                                <x-ui.table.td align="right">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        @if (! $isCurrent)
                                            <x-ui.button type="button" wire:click="switchFiscalYear({{ $fiscalYear['id'] }})">
                                                {{ __('fiscal_years.actions.view') }}
                                            </x-ui.button>
                                        @endif

                                        @if ($isCurrent && $fiscalYear['can_close'])
                                            <x-ui.button type="button" wire:click="openClosingWorkspace({{ $fiscalYear['id'] }})">
                                                {{ __('fiscal_years.actions.open_closing') }}
                                            </x-ui.button>
                                            <x-ui.button type="button" wire:click="openCloseConfirm({{ $fiscalYear['id'] }})">
                                                {{ __('fiscal_years.actions.close_year', ['year' => $fiscalYear['year']]) }}
                                            </x-ui.button>
                                        @elseif ($fiscalYear['can_create_rollover'])
                                            <x-ui.button type="button" wire:click="openRolloverConfirm({{ $fiscalYear['id'] }})">
                                                {{ __('fiscal_years.actions.preview_rollover', ['year' => $fiscalYear['next_year']]) }}
                                            </x-ui.button>
                                        @endif
                                    </div>
                                </x-ui.table.td>
                            </tr>
                        @empty
                            <tr>
                                <x-ui.table.td colspan="4" class="py-12 text-center text-content-muted">
                                    {{ __('fiscal_years.table.empty') }}
                                </x-ui.table.td>
                            </tr>
                        @endforelse
                    </tbody>
                </x-ui.table>
            </x-ui.card-body>
        </x-ui.card>
    </div>

    <x-ui.dialog :show="$showCloseConfirmModal" close-action="closeConfirmModal">
        <x-ui.dialog.header>
            <h2 class="text-lg font-semibold text-content">{{ __('fiscal_years.close_dialog.title') }}</h2>
            <p class="mt-1 text-sm text-content-muted">{{ __('fiscal_years.close_dialog.description') }}</p>
        </x-ui.dialog.header>

        <x-ui.dialog.body class="space-y-5">
            <div>
                <p class="text-sm font-semibold text-content">{{ __('fiscal_years.close_dialog.result_heading') }}</p>
                @if ($closeValidation['closable'])
                    <x-ui.alert variant="success" class="mt-2">
                        {{ __('fiscal_years.close_dialog.success') }}
                    </x-ui.alert>
                @else
                    <div class="mt-2 space-y-2">
                        @foreach ($closeErrorMessages as $message)
                            <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($closeWarningMessages !== [])
                <div>
                    <p class="text-sm font-semibold text-content">{{ __('fiscal_years.close_dialog.warning_heading') }}</p>
                    <div class="mt-2 space-y-2">
                        @foreach ($closeWarningMessages as $message)
                            <x-ui.alert variant="warning">{{ $message }}</x-ui.alert>
                        @endforeach
                    </div>
                </div>
            @endif
        </x-ui.dialog.body>

        <x-ui.dialog.footer>
            <x-ui.button type="button" variant="secondary" wire:click="closeConfirmModal">
                {{ __('fiscal_years.actions.cancel') }}
            </x-ui.button>
            <x-ui.button type="button" wire:click="confirmCloseFiscalYear" :disabled="! $closeValidation['closable']">
                <span wire:loading.remove wire:target="confirmCloseFiscalYear">
                    {{ __('fiscal_years.actions.confirm_close') }}
                </span>
                <span wire:loading wire:target="confirmCloseFiscalYear">
                    {{ __('fiscal_years.actions.closing') }}
                </span>
            </x-ui.button>
        </x-ui.dialog.footer>
    </x-ui.dialog>

    <x-ui.dialog :show="$showRolloverConfirmModal" close-action="closeRolloverConfirmModal" max-width="4xl">
        <x-ui.dialog.header>
            <h2 class="text-lg font-semibold text-content">{{ __('fiscal_years.rollover_dialog.title') }}</h2>
            <p class="mt-1 text-sm text-content-muted">{{ __('fiscal_years.rollover_dialog.description') }}</p>
        </x-ui.dialog.header>

        <x-ui.dialog.body class="grid gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(20rem,0.8fr)]">
                <div class="space-y-5">
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="rounded-card border border-line bg-surface-muted px-4 py-3">
                            <p class="text-xs font-semibold tracking-[0.14em] text-content-muted">{{ __('fiscal_years.rollover_dialog.next_year') }}</p>
                            <p class="mt-1 text-lg font-semibold text-content">{{ $rolloverPreview['next_year'] ? $rolloverPreview['next_year'].'年度' : '-' }}</p>
                        </div>
                        <div class="rounded-card border border-line bg-surface-muted px-4 py-3">
                            <p class="text-xs font-semibold tracking-[0.14em] text-content-muted">{{ __('fiscal_years.rollover_dialog.profit') }}</p>
                            <p class="mt-1 text-lg font-semibold text-content">{{ number_format($rolloverPreview['current_profit']) }}円</p>
                        </div>
                        <div class="rounded-card border border-line bg-surface-muted px-4 py-3">
                            <p class="text-xs font-semibold tracking-[0.14em] text-content-muted">{{ __('fiscal_years.rollover_dialog.entry_count') }}</p>
                            <p class="mt-1 text-lg font-semibold text-content">{{ count($rolloverPreview['general_opening_entries']) + count($rolloverPreview['fixed_asset_opening_entries']) + ($rolloverPreview['capital_entry'] ? 1 : 0) }}件</p>
                        </div>
                    </div>

                    <div class="overflow-hidden rounded-card border border-line">
                        <div class="border-b border-line bg-surface-muted px-4 py-3">
                            <h3 class="text-sm font-semibold text-content">{{ __('fiscal_years.rollover_dialog.preview_heading') }}</h3>
                        </div>

                        <x-ui.table>
                            <thead>
                                    <tr>
                                        <x-ui.table.th>{{ __('fiscal_years.rollover_dialog.type') }}</x-ui.table.th>
                                        <x-ui.table.th>{{ __('fiscal_years.rollover_dialog.account') }}</x-ui.table.th>
                                        <x-ui.table.th>{{ __('fiscal_years.rollover_dialog.sub_account') }}</x-ui.table.th>
                                        <x-ui.table.th align="right">{{ __('fiscal_years.rollover_dialog.amount') }}</x-ui.table.th>
                                    </tr>
                            </thead>
                            <tbody>
                                    @foreach ($rolloverPreview['general_opening_entries'] as $entry)
                                        <tr>
                                            <x-ui.table.td>{{ $entry['type'] === 'debit' ? __('fiscal_years.rollover_dialog.debit') : __('fiscal_years.rollover_dialog.credit') }}</x-ui.table.td>
                                            <x-ui.table.td>{{ $entry['account_name'] }}</x-ui.table.td>
                                            <x-ui.table.td class="text-content-muted">{{ $entry['sub_account_name'] }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="font-semibold">{{ number_format($entry['amount']) }}円</x-ui.table.td>
                                        </tr>
                                    @endforeach

                                    @foreach ($rolloverPreview['fixed_asset_opening_entries'] as $entry)
                                        <tr>
                                            <x-ui.table.td>{{ __('fiscal_years.rollover_dialog.debit') }}</x-ui.table.td>
                                            <x-ui.table.td>{{ $entry['account_name'] }}</x-ui.table.td>
                                            <x-ui.table.td class="text-content-muted">{{ $entry['sub_account_name'] }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="font-semibold">{{ number_format($entry['amount']) }}円</x-ui.table.td>
                                        </tr>
                                    @endforeach

                                    @if ($rolloverPreview['capital_entry'])
                                        <tr class="bg-surface-muted">
                                            <x-ui.table.td>{{ $rolloverPreview['capital_entry']['type'] === 'debit' ? __('fiscal_years.rollover_dialog.debit') : __('fiscal_years.rollover_dialog.credit') }}</x-ui.table.td>
                                            <x-ui.table.td class="font-semibold">{{ $rolloverPreview['capital_entry']['account_name'] }}</x-ui.table.td>
                                            <x-ui.table.td class="text-content-muted">{{ $rolloverPreview['capital_entry']['sub_account_name'] }}</x-ui.table.td>
                                            <x-ui.table.td align="right" class="font-semibold">{{ number_format($rolloverPreview['capital_entry']['amount']) }}円</x-ui.table.td>
                                        </tr>
                                    @endif
                            </tbody>
                            <tfoot class="bg-surface-muted text-sm">
                                    <tr>
                                        <td colspan="3" class="border-b border-line px-4 py-3 text-right font-semibold text-content-muted">{{ __('fiscal_years.rollover_dialog.debit_total') }}</td>
                                        <td class="border-b border-line px-4 py-3 text-right font-semibold text-content">{{ number_format($rolloverDebitTotal) }}円</td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="px-4 py-3 text-right font-semibold text-content-muted">{{ __('fiscal_years.rollover_dialog.credit_total') }}</td>
                                        <td class="px-4 py-3 text-right font-semibold text-content">{{ number_format($rolloverCreditTotal) }}円</td>
                                    </tr>
                            </tfoot>
                        </x-ui.table>
                    </div>
                </div>

                <div class="space-y-5">
                    <section class="rounded-card border border-line bg-surface-muted px-5 py-4">
                        <h3 class="text-sm font-semibold text-content">{{ __('fiscal_years.rollover_dialog.settings_heading') }}</h3>

                        <div class="mt-4">
                            <div>
                                <p class="text-sm font-medium text-content">{{ __('fiscal_years.rollover_dialog.taxable_heading') }}</p>
                                <div class="mt-2 grid gap-2">
                                    <label @class([
                                        'flex cursor-pointer items-start gap-3 rounded-card border px-3 py-3 transition',
                                        'border-line bg-surface hover:bg-surface-muted' => $nextYearIsTaxable !== false,
                                        'border-action-primary bg-action-primary text-action-primary-fg' => $nextYearIsTaxable === false,
                                    ])>
                                        <input type="radio" wire:model.live="nextYearIsTaxable" value="0" class="sr-only">
                                        <span>
                                            <span @class([
                                                'block text-sm font-semibold',
                                                'text-content' => $nextYearIsTaxable !== false,
                                                'text-action-primary-fg' => $nextYearIsTaxable === false,
                                            ])>{{ __('fiscal_years.rollover_dialog.tax_exempt') }}</span>
                                            <span @class([
                                                'block text-xs',
                                                'text-content-muted' => $nextYearIsTaxable !== false,
                                                'text-action-primary-fg' => $nextYearIsTaxable === false,
                                            ])>{{ __('fiscal_years.rollover_dialog.tax_exempt_description') }}</span>
                                        </span>
                                    </label>
                                    <label @class([
                                        'flex cursor-pointer items-start gap-3 rounded-card border px-3 py-3 transition',
                                        'border-line bg-surface hover:bg-surface-muted' => $nextYearIsTaxable !== true,
                                        'border-action-primary bg-action-primary text-action-primary-fg' => $nextYearIsTaxable === true,
                                    ])>
                                        <input type="radio" wire:model.live="nextYearIsTaxable" value="1" class="sr-only">
                                        <span>
                                            <span @class([
                                                'block text-sm font-semibold',
                                                'text-content' => $nextYearIsTaxable !== true,
                                                'text-action-primary-fg' => $nextYearIsTaxable === true,
                                            ])>{{ __('fiscal_years.rollover_dialog.taxable') }}</span>
                                            <span @class([
                                                'block text-xs',
                                                'text-content-muted' => $nextYearIsTaxable !== true,
                                                'text-action-primary-fg' => $nextYearIsTaxable === true,
                                            ])>{{ __('fiscal_years.rollover_dialog.taxable_description') }}</span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
        </x-ui.dialog.body>

        <x-ui.dialog.footer>
            <x-ui.button type="button" variant="secondary" wire:click="closeRolloverConfirmModal">
                {{ __('fiscal_years.actions.cancel') }}
            </x-ui.button>
            <x-ui.button type="button" wire:click="confirmCreateNextFiscalYearFromRollover">
                <span wire:loading.remove wire:target="confirmCreateNextFiscalYearFromRollover">{{ __('fiscal_years.actions.create_next_year') }}</span>
                <span wire:loading wire:target="confirmCreateNextFiscalYearFromRollover">{{ __('fiscal_years.actions.creating_next_year') }}</span>
            </x-ui.button>
        </x-ui.dialog.footer>
    </x-ui.dialog>
</x-ui.page>
