<div class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
    <div class="space-y-2">
        @if ($todo->due_on !== null)
            <div class="text-xs font-semibold uppercase tracking-[0.16em] text-amber-700">
                期限 {{ $todo->due_on->format('Y-m-d') }}
            </div>
        @endif

        <h2 class="text-xl font-semibold tracking-tight text-slate-900">{{ $todo->title }}</h2>

        <x-todo-body :body="$todo->body" />
    </div>

    <form wire:submit="submit" class="mt-6 space-y-5">
        <p class="text-sm leading-6 text-slate-700">
            {{ __('setup_todos.business_credit_card.form.description') }}
        </p>

        @php($itemSchema = $schema['credit_cards']['item_schema'] ?? [])

        <div class="space-y-4">
            @foreach (($inputs['credit_cards'] ?? []) as $index => $creditCard)
                <section wire:key="todo-{{ $todo->id }}-business-credit-card-{{ $index }}"
                    class="rounded border border-slate-200 bg-slate-50 p-4">
                    <div class="space-y-5">
                        <div class="grid gap-2">
                            <x-input-label :value="__('setup_todos.business_credit_card.form.issuer_label')" />
                            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-5">
                                @foreach (($itemSchema['issuer_key']['options'] ?? []) as $value => $label)
                                    <button type="button"
                                        wire:click="$set('inputs.credit_cards.{{ $index }}.issuer_key', '{{ $value }}')"
                                        class="{{ data_get($inputs, 'credit_cards.'.$index.'.issuer_key') === $value ? 'border-blue-600 bg-blue-50 text-blue-700 ring-2 ring-blue-200' : 'border-slate-200 text-slate-700 hover:border-slate-300' }} rounded-xl border px-4 py-3 text-sm font-medium transition">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('inputs.credit_cards.'.$index.'.issuer_key')" class="mt-1" />
                        </div>

                        @if (data_get($inputs, 'credit_cards.'.$index.'.issuer_key') === 'other')
                            <div>
                                <x-input-label :value="__('setup_todos.business_credit_card.form.issuer_other_label')" />
                                <x-text-input wire:model="inputs.credit_cards.{{ $index }}.issuer_other"
                                    class="mt-1 block w-full"
                                    :placeholder="__('setup_todos.business_credit_card.form.issuer_other_placeholder')" />
                                <x-input-error :messages="$errors->get('inputs.credit_cards.'.$index.'.issuer_other')" class="mt-2" />
                            </div>
                        @endif

                        <div class="grid gap-2">
                            <x-input-label :value="__('setup_todos.business_credit_card.form.network_label')" />
                            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                @foreach (($itemSchema['network']['options'] ?? []) as $value => $label)
                                    <button type="button"
                                        wire:click="$set('inputs.credit_cards.{{ $index }}.network', '{{ $value }}')"
                                        class="{{ data_get($inputs, 'credit_cards.'.$index.'.network') === $value ? 'border-blue-600 bg-blue-50 text-blue-700 ring-2 ring-blue-200' : 'border-slate-200 text-slate-700 hover:border-slate-300' }} rounded-xl border px-4 py-3 text-sm font-medium transition">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('inputs.credit_cards.'.$index.'.network')" class="mt-1" />
                        </div>

                        <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_auto] md:items-start">
                            <div>
                                <x-input-label :value="__('setup_todos.business_credit_card.form.last_four_label')" />
                                <x-text-input wire:model="inputs.credit_cards.{{ $index }}.last_four"
                                    class="mt-1 block w-full"
                                    :placeholder="__('setup_todos.business_credit_card.form.last_four_placeholder')" />
                                <p class="mt-2 text-sm text-slate-500">
                                    {{ __('setup_todos.business_credit_card.form.last_four_help') }}
                                </p>
                                <x-input-error :messages="$errors->get('inputs.credit_cards.'.$index.'.last_four')" class="mt-2" />
                            </div>

                            <div class="md:pt-7">
                                <x-ui.button-delete type="button" wire:click="removeItem('credit_cards', {{ $index }})" class="w-full md:w-auto" />
                            </div>
                        </div>
                    </div>
                </section>
            @endforeach

            <div>
                <x-ui.button-add type="button" wire:click="addItem('credit_cards')">{{ __('setup_todos.business_credit_card.form.add_button') }}</x-ui.button-add>
            </div>

            <x-input-error :messages="$errors->get('inputs.credit_cards')" />
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
            <x-ui.button-cancel type="button" wire:click="complete" wire:loading.attr="disabled">{{ __('setup_todos.business_credit_card.form.skip_button') }}</x-ui.button-cancel>

            <x-ui.button-submit wire:loading.attr="disabled">{{ __('setup_todos.business_credit_card.form.submit_button') }}</x-ui.button-submit>
        </div>

        <p class="text-sm text-slate-500">
            {{ __('setup_todos.business_credit_card.form.footer') }}
        </p>
    </form>
</div>
