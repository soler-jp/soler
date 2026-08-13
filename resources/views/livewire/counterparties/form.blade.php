<x-ui.card>
    @if ($isTodoMode)
        <div class="border-b border-line px-4 py-4">
            <div class="space-y-2">
                @if ($todo?->due_on !== null)
                    <div class="text-xs font-semibold uppercase tracking-[0.16em] text-status-warning-fg">
                        {{ __('counterparties.form.due_on', ['date' => $todo->due_on->format('Y-m-d')]) }}
                    </div>
                @endif

                <h2 class="text-xl font-semibold tracking-tight text-content">{{ $todo?->title }}</h2>

                <x-todo-body :body="$todo?->body" />
            </div>
        </div>
    @else
        <x-ui.card-header>
            {{ __('counterparties.create.title') }}
        </x-ui.card-header>
    @endif

    @if ($noticeMessage !== null)
        <div class="mx-4 mt-4 rounded-card border border-status-success-border bg-status-success px-4 py-3 text-sm text-status-success-fg">
            {{ $noticeMessage }}
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="mx-4 mt-4 rounded-card border border-status-danger-border bg-status-danger px-4 py-3 text-sm text-status-danger-fg">
            {{ $errorMessage }}
        </div>
    @endif

    <form wire:submit="submit" class="space-y-5 px-4 py-4">
        <p class="text-sm leading-6 text-content-muted">
            @if ($isTodoMode)
                {!! __('setup_todos.counterparty.form.description') !!}
            @else
                {{ __('counterparties.form.description') }}
            @endif
        </p>

        <div class="space-y-4">
            @foreach (($inputs['counterparties'] ?? []) as $index => $counterparty)
                <section wire:key="counterparty-form-{{ $index }}"
                    class="rounded-card border border-line bg-surface-muted p-4">
                    <div class="space-y-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <div>
                                <x-input-label :value="__('counterparties.fields.name')" />
                                <x-ui.input wire:model="inputs.counterparties.{{ $index }}.name"
                                    :placeholder="__('counterparties.placeholders.name')" />
                                <x-input-error :messages="$errors->get('inputs.counterparties.'.$index.'.name')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label :value="__('counterparties.fields.registration_number')" />
                                <x-ui.input wire:model="inputs.counterparties.{{ $index }}.registration_number"
                                    :placeholder="__('counterparties.placeholders.registration_number')" />
                                <x-input-error :messages="$errors->get('inputs.counterparties.'.$index.'.registration_number')" class="mt-2" />
                            </div>
                        </div>

                        <div>
                            <x-input-label :value="__('counterparties.fields.qualification_status')" />
                            <div class="flex flex-wrap gap-2">
                                @foreach (\App\Models\Counterparty::QUALIFICATION_STATUSES as $status)
                                    <x-ui.button
                                        type="button"
                                        variant="{{ $counterparty['qualification_status'] === $status ? 'primary' : 'secondary' }}"
                                        wire:click="$set('inputs.counterparties.{{ $index }}.qualification_status', '{{ $status }}')"
                                    >
                                        {{ __('counterparties.qualification_status.'.$status) }}
                                    </x-ui.button>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('inputs.counterparties.'.$index.'.qualification_status')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label :value="__('counterparties.fields.notes')" />
                            <textarea wire:model="inputs.counterparties.{{ $index }}.notes" rows="3"
                                class="mt-1 block w-full rounded-control border border-line bg-surface-muted px-3 py-2 text-sm text-content focus:border-focus focus:bg-surface focus:outline-none focus:ring-2 focus:ring-focus"
                                placeholder="{{ __('counterparties.placeholders.notes') }}"></textarea>
                            <x-input-error :messages="$errors->get('inputs.counterparties.'.$index.'.notes')" class="mt-2" />
                        </div>

                        @if ($isTodoMode || ! $singleMode)
                            <div class="flex justify-end">
                                <x-ui.button-delete type="button" wire:click="removeItem('counterparties', {{ $index }})" class="w-full sm:w-auto" />
                            </div>
                        @endif
                    </div>
                </section>
            @endforeach

            @if ($isTodoMode)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <x-ui.button-add type="button" wire:click="addItem('counterparties')">
                        {{ __('setup_todos.counterparty.form.add_button') }}
                    </x-ui.button-add>
                </div>
            @endif

            @if (! $isTodoMode)
                <div class="flex flex-wrap items-center justify-end gap-3">
                    <x-ui.button-submit wire:loading.attr="disabled">
                        {{ __('counterparties.form.submit_button') }}
                    </x-ui.button-submit>
                </div>
            @endif

            @if ($isTodoMode)
                <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                    <x-ui.button-cancel type="button" wire:click="complete" wire:loading.attr="disabled">
                        {{ __('setup_todos.counterparty.form.skip_button') }}
                    </x-ui.button-cancel>

                    <x-ui.button-submit wire:loading.attr="disabled">
                        {{ __('setup_todos.counterparty.form.submit_button') }}
                    </x-ui.button-submit>
                </div>
            @endif

            <x-input-error :messages="$errors->get('inputs.counterparties')" />
        </div>

        <p class="text-sm text-content-muted">
            @if ($isTodoMode)
                {{ __('setup_todos.counterparty.form.footer') }}
            @else
                {{ __('counterparties.form.footer') }}
            @endif
        </p>
    </form>
</x-ui.card>
