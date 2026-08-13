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
        <div class="mx-4 mt-4">
            <x-ui.alert variant="success">{{ $noticeMessage }}</x-ui.alert>
        </div>
    @endif

    @if ($errorMessage !== null)
        <div class="mx-4 mt-4">
            <x-ui.alert variant="danger">{{ $errorMessage }}</x-ui.alert>
        </div>
    @endif

    <form wire:submit="submit" class="space-y-5 px-4 py-4">
        @php
            $qualificationStatusOptions = collect(\App\Models\Counterparty::QUALIFICATION_STATUSES)
                ->mapWithKeys(fn ($status) => [$status => __('counterparties.qualification_status.'.$status)])
                ->all();
        @endphp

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
                        <div class="flex flex-wrap items-start gap-x-8 gap-y-4">
                            <x-ui.field
                                class="w-[28rem]"
                                :label="__('counterparties.fields.name')"
                                :error="$errors->first('inputs.counterparties.'.$index.'.name')">
                                <x-ui.input wire:model="inputs.counterparties.{{ $index }}.name"
                                    :placeholder="__('counterparties.placeholders.name')" />
                            </x-ui.field>

                            <x-ui.field
                                class="shrink-0"
                                :label="__('counterparties.fields.qualification_status')"
                                :error="$errors->first('inputs.counterparties.'.$index.'.qualification_status')">
                                <x-ui.option-group
                                    variant="segmented"
                                    :options="$qualificationStatusOptions"
                                    :selected="$counterparty['qualification_status']"
                                    wire-set="inputs.counterparties.{{ $index }}.qualification_status" />
                            </x-ui.field>

                            <x-ui.field
                                class="w-full w-[16ch]"
                                :label="__('counterparties.fields.registration_number')"
                                :error="$errors->first('inputs.counterparties.'.$index.'.registration_number')">
                                <x-ui.input wire:model="inputs.counterparties.{{ $index }}.registration_number"
                                    :placeholder="__('counterparties.placeholders.registration_number')" />
                            </x-ui.field>
                        </div>

                        <x-ui.field
                            :label="__('counterparties.fields.notes')"
                            :error="$errors->first('inputs.counterparties.'.$index.'.notes')">
                            <x-ui.textarea wire:model="inputs.counterparties.{{ $index }}.notes"
                                :placeholder="__('counterparties.placeholders.notes')" />
                        </x-ui.field>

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
