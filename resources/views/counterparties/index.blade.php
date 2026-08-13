<x-app-layout>
    <div class="py-12">
        <div class="w-full px-4 sm:px-6 lg:px-8">
            <div class="max-w-5xl py-6">
                <div class="mb-6">
                    <livewire:counterparties.form :single-mode="true" />
                </div>
                <livewire:counterparties.manage />
            </div>
        </div>
    </div>
</x-app-layout>
