<div class="space-y-6">
    @if ($noticeMessage !== null)
        <p class="rounded-card border border-status-success-border bg-status-success px-4 py-3 text-sm text-status-success-fg">
            {{ $noticeMessage }}
        </p>
    @endif

    <x-ui.card>
        <x-ui.card-header>
            {{ __('counterparties.create.title') }}
        </x-ui.card-header>

        <form wire:submit="create" class="space-y-4 px-4 py-4">
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-semibold text-content">
                        {{ __('counterparties.fields.name') }}
                    </label>
                    <x-ui.input wire:model="form.name" :placeholder="__('counterparties.placeholders.name')" />
                    @error('form.name')
                        <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="mb-1 block text-sm font-semibold text-content">
                        {{ __('counterparties.fields.registration_number') }}
                    </label>
                    <x-ui.input wire:model="form.registration_number" :placeholder="__('counterparties.placeholders.registration_number')" />
                    @error('form.registration_number')
                        <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-content">
                    {{ __('counterparties.fields.qualification_status') }}
                </label>
                <div class="flex flex-wrap gap-2">
                    @foreach ($qualificationStatuses as $option)
                        <x-ui.button
                            type="button"
                            variant="{{ $form['qualification_status'] === $option['value'] ? 'primary' : 'secondary' }}"
                            wire:click="$set('form.qualification_status', '{{ $option['value'] }}')"
                        >
                            {{ $option['label'] }}
                        </x-ui.button>
                    @endforeach
                </div>
                @error('form.qualification_status')
                    <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="mb-1 block text-sm font-semibold text-content">
                    {{ __('counterparties.fields.notes') }}
                </label>
                <textarea wire:model="form.notes" rows="3"
                    class="block w-full rounded-control border border-line bg-surface px-3 py-2 text-sm text-content focus:border-focus focus:outline-none focus:ring-1 focus:ring-focus"
                    placeholder="{{ __('counterparties.placeholders.notes') }}"></textarea>
                @error('form.notes')
                    <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex justify-end">
                <x-ui.button type="submit" variant="confirm">
                    {{ __('counterparties.actions.create') }}
                </x-ui.button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card>
        <x-ui.card-header>
            {{ __('counterparties.list.title') }}
        </x-ui.card-header>

        <div class="px-4 py-4">
            @if ($counterparties->isEmpty())
                <p class="text-sm text-content-muted">{{ __('counterparties.list.empty') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-sm">
                        <thead class="border-b border-line text-left text-xs uppercase tracking-wider text-content-muted">
                            <tr>
                                <th class="px-3 py-2">{{ __('counterparties.fields.name') }}</th>
                                <th class="px-3 py-2">{{ __('counterparties.fields.registration_number') }}</th>
                                <th class="px-3 py-2">{{ __('counterparties.fields.qualification_status') }}</th>
                                <th class="px-3 py-2">{{ __('counterparties.fields.usage') }}</th>
                                <th class="px-3 py-2 text-right">{{ __('counterparties.fields.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($counterparties as $counterparty)
                                @php
                                    $isViewing = in_array($counterparty->id, $viewingTransactionsIds, true);
                                    $viewDisabled = (int) $counterparty->transactions_count === 0;
                                @endphp
                                @if ($editingId === $counterparty->id)
                                    <tr class="bg-surface-muted/30" wire:key="counterparty-edit-{{ $counterparty->id }}">
                                        <td colspan="5" class="px-3 py-4">
                                            <div class="space-y-4">
                                                <div class="grid gap-4 md:grid-cols-2">
                                                    <div>
                                                        <label class="mb-1 block text-xs font-semibold text-content-muted">
                                                            {{ __('counterparties.fields.name') }}
                                                        </label>
                                                        <x-ui.input wire:model="editForm.name" />
                                                        @error('editForm.name')
                                                            <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                                        @enderror
                                                    </div>
                                                    <div>
                                                        <label class="mb-1 block text-xs font-semibold text-content-muted">
                                                            {{ __('counterparties.fields.registration_number') }}
                                                        </label>
                                                        <x-ui.input wire:model="editForm.registration_number" />
                                                        @error('editForm.registration_number')
                                                            <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                                        @enderror
                                                    </div>
                                                </div>

                                                <div>
                                                    <label class="mb-1 block text-xs font-semibold text-content-muted">
                                                        {{ __('counterparties.fields.qualification_status') }}
                                                    </label>
                                                    <div class="flex flex-wrap gap-2">
                                                        @foreach ($qualificationStatuses as $option)
                                                            @php
                                                                $isCurrentUnknown = $counterparty->qualification_status === \App\Models\Counterparty::QUALIFICATION_STATUS_UNKNOWN;
                                                                $isUnknownOption = $option['value'] === \App\Models\Counterparty::QUALIFICATION_STATUS_UNKNOWN;
                                                                $isDisabled = $isUnknownOption && ! $isCurrentUnknown;
                                                            @endphp
                                                            <x-ui.button
                                                                type="button"
                                                                variant="{{ $editForm['qualification_status'] === $option['value'] ? 'primary' : 'secondary' }}"
                                                                wire:click="$set('editForm.qualification_status', '{{ $option['value'] }}')"
                                                                :disabled="$isDisabled"
                                                            >
                                                                {{ $option['label'] }}
                                                            </x-ui.button>
                                                        @endforeach
                                                    </div>
                                                    <p class="mt-1 text-xs text-content-muted">
                                                        {{ __('counterparties.help.qualification_status') }}
                                                    </p>
                                                    @error('editForm.qualification_status')
                                                        <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                                    @enderror
                                                </div>

                                                <div>
                                                    <label class="mb-1 block text-xs font-semibold text-content-muted">
                                                        {{ __('counterparties.fields.notes') }}
                                                    </label>
                                                    <textarea wire:model="editForm.notes" rows="3"
                                                        class="block w-full rounded-control border border-line bg-surface px-3 py-2 text-sm text-content focus:border-focus focus:outline-none focus:ring-1 focus:ring-focus"></textarea>
                                                    @error('editForm.notes')
                                                        <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                                    @enderror
                                                </div>

                                                <div class="flex justify-end gap-2">
                                                    <x-ui.button type="button" variant="secondary" wire:click="cancelEdit">
                                                        {{ __('counterparties.actions.cancel') }}
                                                    </x-ui.button>
                                                    <x-ui.button type="button" variant="confirm" wire:click="update">
                                                        {{ __('counterparties.actions.update') }}
                                                    </x-ui.button>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @else
                                    <tr wire:key="counterparty-row-{{ $counterparty->id }}">
                                        <td class="px-3 py-3 align-top">
                                            <div class="font-semibold text-content">{{ $counterparty->name }}</div>
                                            @if ($counterparty->notes)
                                                <p class="mt-1 whitespace-pre-line text-xs text-content-muted">{{ $counterparty->notes }}</p>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 align-top text-content">
                                            {{ $counterparty->registration_number ?: '—' }}
                                        </td>
                                        <td class="px-3 py-3 align-top text-content">
                                            {{ __('counterparties.qualification_status.'.$counterparty->qualification_status) }}
                                        </td>
                                        <td class="px-3 py-3 align-top text-content-muted">
                                            {{ __('counterparties.list.usage_summary', [
                                                'transactions' => (int) $counterparty->transactions_count,
                                                'plans' => (int) $counterparty->recurring_transaction_plans_count,
                                            ]) }}
                                        </td>
                                        <td class="px-3 py-3 align-top text-right">
                                            <div class="flex flex-wrap items-center justify-end gap-3">
                                                @if ($isViewing)
                                                    <button
                                                        type="button"
                                                        wire:click="closeTransactions({{ $counterparty->id }})"
                                                        class="text-xs text-content-muted underline-offset-2 hover:text-content hover:underline focus:outline-none focus-visible:underline"
                                                    >
                                                        ▲ {{ __('counterparties.actions.hide_transactions') }}
                                                    </button>
                                                @else
                                                    <button
                                                        type="button"
                                                        wire:click="viewTransactions({{ $counterparty->id }})"
                                                        @disabled($viewDisabled)
                                                        class="text-xs text-content-muted underline-offset-2 hover:text-content hover:underline focus:outline-none focus-visible:underline disabled:cursor-not-allowed disabled:opacity-40 disabled:no-underline"
                                                    >
                                                        ▼ {{ __('counterparties.actions.view_transactions') }}
                                                    </button>
                                                @endif
                                                <x-ui.button type="button" variant="secondary" wire:click="edit({{ $counterparty->id }})">
                                                    {{ __('counterparties.actions.edit') }}
                                                </x-ui.button>
                                                <x-ui.button
                                                    type="button"
                                                    variant="danger"
                                                    wire:click="delete({{ $counterparty->id }})"
                                                    wire:confirm="{{ __('counterparties.list.delete_confirm') }}"
                                                >
                                                    {{ __('counterparties.actions.delete') }}
                                                </x-ui.button>
                                            </div>
                                        </td>
                                    </tr>

                                    @if ($isViewing)
                                        @php
                                            $transactionRows = $transactionRowsByCounterparty->get($counterparty->id, collect());
                                        @endphp
                                        <tr class="bg-surface-muted/30" wire:key="counterparty-transactions-{{ $counterparty->id }}">
                                            <td colspan="5" class="px-3 py-4">
                                                <div class="mb-2 flex items-center justify-between">
                                                    <p class="text-sm font-semibold text-content">
                                                        {{ __('counterparties.transactions.title', [
                                                            'name' => $counterparty->name,
                                                            'year' => $currentFiscalYear->year,
                                                        ]) }}
                                                    </p>
                                                </div>

                                                @if ($transactionRows->isEmpty())
                                                    <p class="text-sm text-content-muted">
                                                        {{ __('counterparties.transactions.empty') }}
                                                    </p>
                                                @else
                                                    <div class="overflow-x-auto">
                                                        <table class="w-full min-w-[640px] text-sm">
                                                            <thead class="border-b border-line text-left text-xs uppercase tracking-wider text-content-muted">
                                                                <tr>
                                                                    <th class="px-2 py-2">{{ __('counterparties.transactions.headers.date') }}</th>
                                                                    <th class="px-2 py-2">{{ __('counterparties.transactions.headers.description') }}</th>
                                                                    <th class="px-2 py-2">{{ __('counterparties.transactions.headers.debit') }}</th>
                                                                    <th class="px-2 py-2">{{ __('counterparties.transactions.headers.credit') }}</th>
                                                                    <th class="px-2 py-2 text-right">{{ __('counterparties.transactions.headers.amount') }}</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody class="divide-y divide-line">
                                                                @foreach ($transactionRows as $row)
                                                                    <tr wire:key="counterparty-{{ $counterparty->id }}-transaction-{{ $row['id'] }}">
                                                                        <td class="whitespace-nowrap px-2 py-2 text-content">{{ $row['date'] }}</td>
                                                                        <td class="px-2 py-2 text-content">{{ $row['description'] }}</td>
                                                                        <td class="px-2 py-2 text-content">{{ $row['debit'] }}</td>
                                                                        <td class="px-2 py-2 text-content">{{ $row['credit'] }}</td>
                                                                        <td class="whitespace-nowrap px-2 py-2 text-right tabular-nums text-content">{{ number_format($row['amount']) }}</td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endif
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </x-ui.card>
</div>
