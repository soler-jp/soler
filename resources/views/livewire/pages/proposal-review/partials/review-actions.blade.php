<div class="flex min-w-[11rem] flex-col gap-2">
    <x-ui.button wire:click="approve" :disabled="$isFinalized">
        {{ $approveActionLabel }}
    </x-ui.button>
    <x-ui.button variant="secondary" wire:click="reject" :disabled="$isFinalized"
        wire:confirm="{{ __('proposals.review.actions.reject') }}?">
        {{ __('proposals.review.actions.reject') }}
    </x-ui.button>
</div>
