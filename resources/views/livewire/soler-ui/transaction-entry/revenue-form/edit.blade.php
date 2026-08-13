<div>
    <x-ui.card variant="revenue">
        @if ($showHeader)
            <x-ui.card-header variant="revenue">
                {{ __('transactions.revenue_form.edit.title') }}
            </x-ui.card-header>
        @endif

        <div class="p-4 space-y-4">
            @include('livewire.soler-ui.transaction-entry.revenue-form.partials.form-body')

            <div class="flex justify-end gap-2 pt-1">
                <x-ui.button variant="secondary" type="button" wire:click="cancel">
                    {{ __('transactions.revenue_form.actions.cancel') }}
                </x-ui.button>
                <x-ui.button variant="confirm" type="button" wire:click="submit"
                    :disabled="$this->amountInputInvalid()" class="block shrink-0 min-w-[11rem]">
                    <span class="{{ $this->amountDisplay() !== '' ? 'font-mono text-base tabular-nums' : '' }}">{{ $this->amountSubmitLabel() }}</span>
                </x-ui.button>
            </div>
        </div>
    </x-ui.card>
</div>
