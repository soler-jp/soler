<div class="mx-auto w-full max-w-5xl space-y-8"
    x-on:setup-wizard-step-changed.window="window.scrollTo({ top: 0, behavior: 'smooth' })">
    @if ($submitError)
        <div class="rounded-card border border-status-danger-border bg-status-danger px-4 py-3 text-sm text-status-danger-fg">
            {{ $submitError }}
        </div>
    @endif

    <div class="space-y-3">
        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-content-muted">Initial Setup</p>
        <div class="flex flex-wrap gap-x-3 gap-y-2 text-sm text-content-muted xl:flex-nowrap xl:justify-between xl:gap-x-4">
            @foreach ([
                1 => '1. 事業名',
                2 => '2. 記録を始める年',
                3 => '3. 開始状態',
                4 => '4. 確認すること',
                5 => '5. 消費税申告',
                6 => '6. 確認',
            ] as $index => $label)
                @php($isReachable = $index <= $max_unlocked_step)
                <button type="button" wire:click="goToStep({{ $index }})"
                    @disabled(! $isReachable)
                    @class([
                        'px-1 py-1 text-left leading-5 transition xl:flex-none',
                        'font-bold text-brand' => $step === $index,
                        'text-content-muted hover:text-content' => $step !== $index && $isReachable,
                        'cursor-not-allowed text-content-muted/60' => ! $isReachable,
                    ])">
                    {{ $label }}
                </button>
            @endforeach

            <div aria-hidden="true" class="hidden xl:block xl:w-12 xl:flex-none"></div>
        </div>
    </div>

    <div class="rounded-card border border-line bg-surface p-6 shadow-card sm:p-10">
        @if ($step === 1)
            <div class="space-y-6">
                <div class="space-y-2">
                    <h2 class="text-3xl font-semibold tracking-tight text-content">あなたの屋号を教えてください</h2>
                    <p class="text-sm leading-6 text-content-muted">
                        開業届で申請した屋号を入力するか、「個人事業」など任意の文字列でも構いません。<br>あとで修正できます。
                    </p>
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold text-content">事業名</label>
                    <x-ui.input type="text" wire:model="name" class="px-4 py-3 text-base" />
                    @error('name')
                        <p class="mt-2 text-sm text-status-danger-fg">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        @endif

        @if ($step === 2)
            <div class="space-y-6">
                <div class="space-y-2">
                    <h2 class="text-3xl font-semibold tracking-tight text-content">何年の分から記録を始めますか？</h2>
                    <p class="text-sm leading-6 text-status-warning-fg">2022より以前の記帳については未サポートです。</p>
                </div>

                <div class="space-y-3">
                    <label class="block text-sm font-semibold text-content">記録を始める年</label>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ($availableYears as $availableYear)
                            <button type="button" wire:click="$set('year', {{ $availableYear }})"
                                class="{{ $year === $availableYear ? 'border-transparent bg-action-primary text-action-primary-fg shadow-card' : 'border-line bg-surface-muted text-content hover:bg-surface' }} rounded-control border px-4 py-4 text-left transition">
                                <span class="block text-base font-semibold">{{ $availableYear }}年</span>
                            </button>
                        @endforeach
                    </div>
                    @error('year')
                        <p class="mt-2 text-sm text-status-danger-fg">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        @endif

        @if ($step === 3)
            <div class="space-y-6">
                <div class="space-y-2">
                    <h2 class="text-3xl font-semibold tracking-tight text-content">{{ $this->yearLabel() }}は、どの状態ですか？</h2>
                    <p class="text-sm leading-6 text-content-muted">
                        {{ $this->yearLabel() }}が、前年の決算書から引き継ぐ年なのか、この年に新しく事業を始めた年なのかを選んでください。
                    </p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <button type="button" wire:click="$set('opening_context', 'first_year')"
                        class="rounded-card border px-6 py-6 text-left transition {{ $opening_context === 'first_year' ? 'border-transparent bg-action-primary text-action-primary-fg shadow-card' : 'border-line bg-surface-muted text-content hover:bg-surface' }}">
                        <p class="text-lg font-semibold">{{ $this->yearLabel() }}に新しく事業を始めた</p>
                        <p class="mt-3 text-sm leading-6 {{ $opening_context === 'first_year' ? 'text-action-primary-fg/90' : 'text-content-muted' }}">
                            前年の決算書から引き継ぐ金額はありません。開業のために用意した現金・預金などの元手は、このあと入力できます。
                        </p>
                    </button>

                    <button type="button" wire:click="$set('opening_context', 'carry_forward')"
                        class="rounded-card border px-6 py-6 text-left transition {{ $opening_context === 'carry_forward' ? 'border-transparent bg-action-primary text-action-primary-fg shadow-card' : 'border-line bg-surface-muted text-content hover:bg-surface' }}">
                        <p class="text-lg font-semibold">{{ $this->yearLabel() }}より前から事業を続けている</p>
                        <p class="mt-3 text-sm leading-6 {{ $opening_context === 'carry_forward' ? 'text-action-primary-fg/90' : 'text-content-muted' }}">
                            {{ $this->yearLabel() }}の開始時点へ、前年の決算書から現金・銀行口座・売掛金・借入金などを引き継ぎます。詳しい設定は、Soler を始めたあとに行います。
                        </p>
                    </button>
                </div>

                @error('opening_context')
                    <p class="text-sm text-status-danger-fg">{{ $message }}</p>
                @enderror
            </div>
        @endif

        @if ($step === 4)
            <div class="space-y-8">
                <div class="space-y-2">
                    <h2 class="text-3xl font-semibold tracking-tight text-content">これから必要になる設定を確認します</h2>
                </div>

                <div class="rounded-card border border-status-warning-border bg-status-warning px-5 py-4 text-sm leading-6 text-status-warning-fg">
                    <p class="font-semibold">ここで選んだ内容は、使い始めてから変更できます。</p>
                    <p class="mt-1">あとで修正できるので、今わかる範囲で選んで大丈夫です。</p>
                </div>

                <div class="space-y-6">
                    @foreach ($setupQuestionSections as $section)
                        <section class="rounded-card border border-line bg-surface-muted/70 p-6 shadow-card">
                            <div class="space-y-2">
                                <h3 class="text-lg font-semibold text-content">{{ $section['title'] }}</h3>
                                <p class="text-sm leading-6 text-content-muted">{{ $section['description'] }}</p>
                            </div>

                            <div class="mt-5 space-y-5">
                                @foreach ($section['questions'] as $question)
                                    <article class="rounded-card border border-line bg-surface p-5">
                                        <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_13rem] md:items-start">
                                            <div class="min-w-0">
                                                <h4 class="text-base font-semibold text-content">{{ $question['title'] }}</h4>
                                                <p class="mt-2 text-sm leading-6 text-content-muted">{{ $question['description'] }}</p>
                                            </div>

                                            <div class="grid gap-3 sm:grid-cols-2 md:grid-cols-2 md:self-center">
                                                @foreach (['yes' => 'はい', 'no' => 'いいえ'] as $value => $label)
                                                    <button type="button" wire:click="$set('{{ $question['field'] }}', '{{ $value }}')"
                                                        class="rounded-control border px-4 py-3 text-sm font-medium transition {{ data_get($this, $question['field']) === $value ? 'border-transparent bg-action-primary text-action-primary-fg shadow-card' : 'border-line bg-surface text-content hover:bg-surface-muted' }}">
                                                        {{ $label }}
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>

                                        @error($question['field'])
                                            <p class="mt-2 text-sm text-status-danger-fg">{{ $message }}</p>
                                        @enderror
                                    </article>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($step === 5)
            <div class="space-y-6">
                <div class="space-y-2">
                    <h2 class="text-3xl font-semibold tracking-tight text-content">{{ $year }} 年の消費税の申告は必要ですか？</h2>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <button type="button" wire:click="$set('is_taxable', true)"
                        class="rounded-card border px-6 py-6 text-left transition {{ $is_taxable ? 'border-transparent bg-action-primary text-action-primary-fg shadow-card' : 'border-line bg-surface-muted text-content hover:bg-surface' }}">
                        <p class="text-lg font-semibold">必要</p>
                        <p class="mt-3 text-sm leading-6 {{ $is_taxable ? 'text-action-primary-fg/90' : 'text-content-muted' }}">課税事業者として記録します。</p>
                    </button>

                    <button type="button" wire:click="$set('is_taxable', false)"
                        class="rounded-card border px-6 py-6 text-left transition {{ ! $is_taxable ? 'border-transparent bg-action-primary text-action-primary-fg shadow-card' : 'border-line bg-surface-muted text-content hover:bg-surface' }}">
                        <p class="text-lg font-semibold">不要</p>
                        <p class="mt-3 text-sm leading-6 {{ ! $is_taxable ? 'text-action-primary-fg/90' : 'text-content-muted' }}">免税事業者として記録します。</p>
                    </button>
                </div>

                @error('is_taxable')
                    <p class="text-sm text-status-danger-fg">{{ $message }}</p>
                @enderror
            </div>
        @endif

        @if ($step === 6)
            <div class="space-y-8">
                <div class="space-y-2">
                    <h2 class="text-3xl font-semibold tracking-tight text-content">Soler を始める準備ができました</h2>
                    <p class="text-sm leading-6 text-content-muted">
                        ここまでの内容をもとに、Soler を使い始める準備をします。詳しい設定が必要なものは、Dashboard に表示されます。
                    </p>
                </div>

                <dl class="grid gap-4 rounded-card border border-line bg-surface-muted p-6 sm:grid-cols-2">
                    <div>
                        <dt class="text-sm font-medium text-content-muted">事業名</dt>
                        <dd class="mt-1 text-base font-semibold text-content">{{ $name }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-content-muted">記録を始める年</dt>
                        <dd class="mt-1 text-base font-semibold text-content">{{ $year }} 年</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-content-muted">開始状態</dt>
                        <dd class="mt-1 text-base font-semibold text-content">
                            {{ $opening_context === 'carry_forward' ? '前年以前から事業を続けている' : 'この年に新しく事業を始めた' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-content-muted">消費税</dt>
                        <dd class="mt-1 text-base font-semibold text-content">{{ $this->consumptionTaxStatusLabel() }}</dd>
                    </div>
                </dl>

                <div class="rounded-card border border-line bg-surface p-6 shadow-card">
                    <h3 class="text-base font-semibold text-content">Dashboard に表示される開始準備</h3>

                    <div class="mt-4 space-y-5">
                        @foreach ($setupQuestionSections as $section)
                            <section class="rounded-card border border-line bg-surface-muted p-4">
                                <h4 class="text-sm font-semibold text-content">{{ $section['title'] }}</h4>
                                <ul class="mt-3 space-y-3 text-sm text-content">
                                    @foreach ($section['questions'] as $question)
                                        @php($answer = data_get($this, $question['field']))
                                        <li class="flex items-start justify-between gap-4 border-b border-line pb-3 last:border-b-0 last:pb-0">
                                            <span class="flex-1">{{ $question['title'] }}</span>
                                            <span class="shrink-0 font-semibold text-content">{{ $this->answerLabel($answer) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </section>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        <div class="mt-10 flex justify-between">
            @if ($step > 1)
                <x-ui.button-back wire:click="previous" />
            @else
                <div></div>
            @endif

            @if ($step < 6)
                <x-ui.button-next wire:click="next" />
            @else
                <x-ui.button-submit wire:click="submit">Soler を始める</x-ui.button-submit>
            @endif
        </div>
    </div>
</div>
