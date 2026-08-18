<x-app-layout>
    <x-ui.page>
        <div class="space-y-6">
            <livewire:recurring.tab-list />

            <div class="space-y-6">
                <livewire:recurring.form />
                {{-- 実行状況（今月分の支払状況を確認・登録） --}}
                {{--
                <livewire:fixed-expense.execution-status :year="$fiscalYear->year" :month="now()->month" />
                --}}
            </div>
        </div>
    </x-ui.page>
</x-app-layout>
