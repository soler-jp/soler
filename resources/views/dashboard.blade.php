<x-app-layout>
    <x-ui.page>
        @if (session()->has('dashboard_message'))
            <x-ui.alert variant="success">{{ session('dashboard_message') }}</x-ui.alert>
        @endif

        @if ($pendingTodos->isNotEmpty())
            <section class="space-y-4">
                <div class="space-y-1">
                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-slate-500">ToDo</p>
                    <h2 class="text-2xl font-semibold tracking-tight text-slate-900">先に進める準備</h2>
                </div>

                <div class="grid gap-4 xl:grid-cols-2">
                    @foreach ($pendingTodos as $todo)
                        @if ($todo->todo_type === \App\Models\Todo::TODO_TYPE_WIZARD_RECURRING_EXPENSES)
                            <livewire:todo-cards.recurring-expense-card :todo="$todo" :key="'recurring-expense-card-'.$todo->id" />
                        @elseif ($todo->todo_type === \App\Models\Todo::TODO_TYPE_WIZARD_OPENING_BALANCE)
                            <livewire:todo-cards.opening-balance-card :todo="$todo" :key="'opening-balance-card-'.$todo->id" />
                        @elseif ($todo->todo_type === \App\Models\Todo::TODO_TYPE_WIZARD_BANK_ACCOUNT)
                            <livewire:forms.business-bank-account-form :todo="$todo" :key="'business-bank-account-form-'.$todo->id" />
                        @elseif ($todo->todo_type === \App\Models\Todo::TODO_TYPE_WIZARD_CASH_ON_HAND)
                            <livewire:forms.cash-on-hand-form :todo="$todo" :key="'cash-on-hand-form-'.$todo->id" />
                        @elseif ($todo->todo_type === \App\Models\Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT)
                            <livewire:forms.private-bank-account-form :todo="$todo" :key="'private-bank-account-form-'.$todo->id" />
                        @elseif ($todo->todo_type === \App\Models\Todo::TODO_TYPE_WIZARD_PRIVATE_CASH)
                            <livewire:forms.private-cash-form :todo="$todo" :key="'private-cash-form-'.$todo->id" />
                        @elseif ($todo->todo_type === \App\Models\Todo::TODO_TYPE_WIZARD_PRIVATE_CREDIT_CARD)
                            <livewire:forms.private-credit-card-form :todo="$todo" :key="'private-credit-card-form-'.$todo->id" />
                        @elseif ($todo->todo_type === \App\Models\Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD)
                            <livewire:forms.business-credit-card-form :todo="$todo" :key="'business-credit-card-form-'.$todo->id" />
                        @elseif ($todo->todo_type === \App\Models\Todo::TODO_TYPE_WIZARD_COUNTERPARTY)
                            <livewire:counterparties.form :todo="$todo" :key="'counterparty-form-'.$todo->id" />
                        @else
                            <livewire:todo-card :todo="$todo" :key="'todo-card-'.$todo->id" />
                        @endif
                    @endforeach
                </div>
            </section>
        @endif

        @if ($shouldPromptNextFiscalYear)
            <livewire:dashboard.next-fiscal-year-prompt :business-unit="$selectedBusinessUnit" />
        @endif

        @if ($shouldPromptPreviousFiscalYearRollover)
            <livewire:dashboard.previous-fiscal-year-rollover-prompt :business-unit="$selectedBusinessUnit" />
        @endif

        <livewire:dashboard.profit-summary :fiscal-year="$selectedBusinessUnit->currentFiscalYear" />

        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2 xl:grid-cols-4">
            <livewire:soler-ui.transaction-entry.revenue-form.standard />
            <livewire:soler-ui.transaction-entry.expense-form.standard />
            <livewire:soler-ui.transaction-entry.purchase-form.standard />
            <livewire:soler-ui.transaction-entry.transfer-form.standard />
        </div>

        <livewire:soler-ui.transaction-entry.revenue-form.weekly />

    </x-ui.page>
</x-app-layout>
