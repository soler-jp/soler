<div>
    <x-ui.card>
        <x-ui.card-body class="space-y-4">
            <div class="space-y-1">
                <h2 class="text-lg font-semibold tracking-tight text-content">
                    {{ __('next_fiscal_year_prompt.heading', ['year' => $nextYear]) }}
                </h2>
                <p class="text-sm text-content-muted">
                    {{ __('next_fiscal_year_prompt.description', [
                        'current_year' => $currentYear,
                        'next_year' => $nextYear,
                    ]) }}
                </p>
            </div>

            @if ($errorMessage)
                <div class="bg-status-danger text-status-danger-fg border border-status-danger-border rounded-card px-3 py-2 text-sm">
                    {{ $errorMessage }}
                </div>
            @endif

            <div>
                <x-ui.button variant="primary" wire:click="openConfirmDialog" wire:loading.attr="disabled">
                    {{ __('next_fiscal_year_prompt.start_button', ['year' => $nextYear]) }}
                </x-ui.button>
            </div>
        </x-ui.card-body>
    </x-ui.card>

    <x-ui.dialog :show="$showConfirmDialog" close-action="closeConfirmDialog">
        <x-ui.dialog.header>
            <h2 class="text-lg font-semibold text-content">
                {{ __('next_fiscal_year_prompt.confirm_dialog.title', ['year' => $nextYear]) }}
            </h2>
        </x-ui.dialog.header>

        <x-ui.dialog.body class="space-y-4">
            <div role="radiogroup" class="grid gap-2 sm:grid-cols-2">
                <x-ui.radio-card
                    value="tax_exempt"
                    :checked="$nextYearTaxSelection === 'tax_exempt'"
                    :label="__('next_fiscal_year_prompt.confirm_dialog.tax_exempt')"
                    wire:model.live="nextYearTaxSelection"
                />
                <x-ui.radio-card
                    value="taxable"
                    :checked="$nextYearTaxSelection === 'taxable'"
                    :label="__('next_fiscal_year_prompt.confirm_dialog.taxable')"
                    wire:model.live="nextYearTaxSelection"
                />
            </div>

            @if (! $currentYearIsTaxable && $nextYearTaxSelection === 'taxable')
                <div class="bg-status-warning text-status-warning-fg border border-status-warning-border rounded-card px-4 py-3 text-sm space-y-3">
                    <p class="font-semibold">
                        {{ __('next_fiscal_year_prompt.confirm_dialog.notice.to_taxable.summary', [
                            'current_year' => $currentYear,
                            'next_year' => $nextYear,
                        ]) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ __('next_fiscal_year_prompt.confirm_dialog.notice.to_taxable.body', [
                            'current_year' => $currentYear,
                        ]) }}
                    </p>
                    <p>
                        <a
                            href="https://www.nta.go.jp/taxes/tetsuzuki/shinsei/annai/shohi/annai/1461_01.htm"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="underline hover:no-underline"
                        >［{{ __('next_fiscal_year_prompt.confirm_dialog.notice.to_taxable.link_text') }}］</a>
                    </p>
                </div>
            @elseif ($currentYearIsTaxable && $nextYearTaxSelection === 'tax_exempt')
                <div class="bg-status-warning text-status-warning-fg border border-status-warning-border rounded-card px-4 py-3 text-sm space-y-3">
                    <p class="font-semibold">
                        {{ __('next_fiscal_year_prompt.confirm_dialog.notice.to_tax_exempt.summary', [
                            'current_year' => $currentYear,
                            'next_year' => $nextYear,
                        ]) }}
                    </p>
                    <p class="whitespace-pre-line">
                        {{ __('next_fiscal_year_prompt.confirm_dialog.notice.to_tax_exempt.body', [
                            'current_year' => $currentYear,
                        ]) }}
                    </p>
                    <p>
                        <a
                            href="https://www.nta.go.jp/taxes/tetsuzuki/shinsei/annai/shohi/annai/1461_02.htm"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="underline hover:no-underline"
                        >［{{ __('next_fiscal_year_prompt.confirm_dialog.notice.to_tax_exempt.link_text') }}］</a>
                    </p>
                </div>
            @endif
        </x-ui.dialog.body>

        <x-ui.dialog.footer>
            <x-ui.button type="button" variant="secondary" wire:click="closeConfirmDialog">
                {{ __('next_fiscal_year_prompt.confirm_dialog.cancel') }}
            </x-ui.button>
            <x-ui.button
                type="button"
                variant="primary"
                wire:click="start"
                wire:loading.attr="disabled"
                :disabled="$nextYearTaxSelection === null"
            >
                @if ($nextYearTaxSelection === null)
                    {{ __('next_fiscal_year_prompt.confirm_dialog.submit_placeholder') }}
                @else
                    {{ __('next_fiscal_year_prompt.confirm_dialog.submit', [
                        'label' => $nextYearTaxSelection === 'taxable'
                            ? __('next_fiscal_year_prompt.confirm_dialog.taxable')
                            : __('next_fiscal_year_prompt.confirm_dialog.tax_exempt'),
                        'year' => $nextYear,
                    ]) }}
                @endif
            </x-ui.button>
        </x-ui.dialog.footer>
    </x-ui.dialog>
</div>
