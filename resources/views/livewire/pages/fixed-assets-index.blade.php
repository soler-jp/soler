@php
    $openingTransferSummary = $this->openingTransferConfirmSummary();
    $editingAsset = $this->editingAsset();
@endphp

<div class="space-y-6">
    <h1 class="text-xl font-semibold text-content">{{ __('fixed_assets.panel.title') }}</h1>

    <div class="space-y-6">

            @if (session()->has('fixed_asset_panel_message'))
                <div class="p-2 rounded-control bg-status-success text-status-success-fg border border-status-success-border text-sm">
                    {{ session('fixed_asset_panel_message') }}
                </div>
            @endif

            @if (session()->has('fixed_asset_panel_error'))
                <div class="p-2 rounded-control bg-status-danger text-status-danger-fg border border-status-danger-border text-sm">
                    {{ session('fixed_asset_panel_error') }}
                </div>
            @endif

            {{-- 期首振替の確認カード --}}
            @if ($openingTransferSummary !== null)
                <div wire:key="opening-transfer-confirm" class="inline-block max-w-full rounded-card border border-status-warning-border bg-status-warning text-status-warning-fg p-4 space-y-3">
                    <h4 class="text-sm font-semibold">{{ __('fixed_assets.opening_transfer.confirm_heading') }}</h4>

                    <dl class="grid grid-cols-1 gap-y-2 text-sm">
                        <div class="flex gap-2">
                            <dt class="text-content-muted w-32 shrink-0">{{ __('fixed_assets.opening_transfer.confirm_labels.name') }}</dt>
                            <dd class="text-content">{{ $openingTransferSummary['asset_name'] }}</dd>
                        </div>
                        <div class="flex gap-2">
                            <dt class="text-content-muted w-32 shrink-0">{{ __('fixed_assets.opening_transfer.confirm_labels.acquisition_date') }}</dt>
                            <dd class="text-content tabular-nums">{{ $openingTransferSummary['acquisition_date'] }}</dd>
                        </div>
                        @if (str_contains($openingTransferSummary['asset_category'], '車'))
                            <div class="flex gap-2">
                                <dt class="text-content-muted w-32 shrink-0">{{ __('fixed_assets.opening_transfer.confirm_labels.first_registration_date') }}</dt>
                                <dd class="text-content tabular-nums">{{ $openingTransferSummary['first_registration_date'] ?? '-' }}</dd>
                            </div>
                        @endif
                        <div class="flex gap-2">
                            <dt class="text-content-muted w-32 shrink-0">{{ __('fixed_assets.opening_transfer.confirm_labels.opening_balance') }}</dt>
                            <dd class="text-content tabular-nums font-semibold">{{ number_format($openingTransferSummary['opening_balance']) }} {{ __('fixed_assets.units.yen') }}</dd>
                        </div>
                    </dl>

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button variant="secondary" type="button" wire:click="cancelOpeningTransferConfirm">
                            {{ __('fixed_assets.opening_transfer.actions.cancel') }}
                        </x-ui.button>
                        <x-ui.button variant="confirm" type="button" wire:click="submitOpeningTransfer" class="min-w-[10rem]">
                            {{ __('fixed_assets.opening_transfer.actions.submit') }}
                        </x-ui.button>
                    </div>
                </div>
            @endif

            {{-- 固定資産一覧 --}}
            <section>
                @if ($this->fixedAssets->isEmpty())
                    <p class="text-sm text-content-muted">{{ __('fixed_assets.panel.empty') }}</p>
                @else
                    <div class="overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                        <x-ui.tab-list>
                            @foreach ($this->visibleCategoryTabs as $tab)
                                @php
                                    $label = $tab === \App\Livewire\Pages\FixedAssetsIndex::CATEGORY_ALL
                                        ? __('fixed_assets.panel.tabs.all')
                                        : $tab;
                                @endphp
                                <x-ui.tab
                                    wire:click="setActiveCategory('{{ $tab }}')"
                                    :active="$active_category === $tab"
                                    role="tab"
                                    aria-selected="{{ $active_category === $tab ? 'true' : 'false' }}"
                                >
                                    {{ $label }}
                                </x-ui.tab>
                            @endforeach
                        </x-ui.tab-list>
                    </div>

                    <x-ui.tab-panel class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="text-left text-content-muted border-b border-line">
                                    <tr>
                                        <th class="py-2 pr-3 font-medium">{{ __('fixed_assets.list.columns.status') }}</th>
                                        <th class="py-2 pr-3 font-medium">{{ __('fixed_assets.list.columns.name') }}</th>
                                        <th class="py-2 pr-3 font-medium">{{ __('fixed_assets.list.columns.acquisition_date') }}</th>
                                        <th class="py-2 pr-3 font-medium text-right">{{ __('fixed_assets.list.columns.acquisition_cost') }}</th>
                                        <th class="py-2 pr-3 font-medium text-right">{{ __('fixed_assets.list.columns.current_year_depreciation_amount') }}</th>
                                        <th class="py-2 pr-3 font-medium text-right">{{ __('fixed_assets.list.depreciation.columns.percent') }}</th>
                                        <th class="py-2 pr-3 font-medium text-right">{{ __('fixed_assets.list.depreciation.columns.deductible_preview') }}</th>
                                        <th class="py-2 pr-3 font-medium text-right"></th>
                                        <th class="py-2 pr-3 font-medium"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    @foreach ($this->filteredFixedAssets as $asset)
                                        @php
                                            $needsOpeningTransfer = $this->assetNeedsOpeningTransfer($asset);
                                            $isExpanded = in_array($asset->id, $expanded_asset_ids, true);
                                    @endphp
                                    <tr wire:key="fixed-asset-{{ $asset->id }}" class="align-middle">
                                        <td class="py-2 pr-3">
                                            <div class="flex flex-col gap-1">
                                                @if ($asset->is_disposed)
                                                    <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-control bg-status-warning text-status-warning-fg border border-status-warning-border">{{ __('fixed_assets.list.status.disposed') }}</span>
                                                @else
                                                    <span class="inline-flex w-fit text-xs px-2 py-0.5 rounded-control bg-status-info text-status-info-fg border border-status-info-border">{{ __('fixed_assets.list.status.in_use') }}</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="py-2 pr-3">
                                            <div class="font-medium text-content">{{ $asset->name }}</div>
                                            @if ($active_category === \App\Livewire\Pages\FixedAssetsIndex::CATEGORY_ALL)
                                                <div class="text-xs text-content-muted">{{ $asset->account?->name }}</div>
                                            @endif
                                        </td>
                                        <td class="py-2 pr-3 tabular-nums text-content">{{ $asset->acquisition_date?->format('Y-m-d') }}</td>
                                        <td class="py-2 pr-3 text-right tabular-nums text-content">{{ number_format($asset->acquisition_cost) }} {{ __('fixed_assets.units.yen') }}</td>
                                        <td class="py-2 pr-3 text-right tabular-nums text-content">
                                            @php $currentYearDepreciationAmount = $this->currentYearDepreciationAmount($asset); @endphp
                                            {{ $currentYearDepreciationAmount !== null ? number_format($currentYearDepreciationAmount).' '.__('fixed_assets.units.yen') : '-' }}
                                        </td>
                                        @php
                                            $currentYearDepreciationEntry = $this->currentYearDepreciationEntry($asset);
                                            $currentYearDepreciationPreview = $this->currentYearDepreciationDeductiblePreview($asset);
                                            $isEditingPostedRatio = $editing_posted_ratio_asset_id === $asset->id;
                                        @endphp
                                        @if ($needsOpeningTransfer)
                                            <td colspan="3" class="py-2 pr-3 text-right align-middle whitespace-nowrap">
                                                <x-ui.button
                                                    type="button"
                                                    variant="primary"
                                                    wire:click="startOpeningTransferConfirm({{ $asset->id }})"
                                                    title="{{ __('fixed_assets.opening_transfer.prompt') }}"
                                                >
                                                    {{ __('fixed_assets.opening_transfer.actions.inline_start') }}
                                                </x-ui.button>
                                            </td>
                                        @else
                                            <td class="py-2 pr-3 text-right align-middle whitespace-nowrap">
                                                @if ($currentYearDepreciationEntry?->isUnposted())
                                                    <div class="inline-flex items-center gap-2">
                                                        <x-ui.input
                                                            type="text"
                                                            inputmode="numeric"
                                                            class="!w-14 px-1.5 text-right"
                                                            wire:model.live="businessUsagePercents.{{ $asset->id }}"
                                                        />
                                                        <span class="text-sm text-content-muted">{{ __('fixed_assets.units.percent') }}</span>
                                                    </div>
                                                @elseif ($currentYearDepreciationEntry !== null && $isEditingPostedRatio)
                                                    <div class="inline-flex items-center gap-2">
                                                        <x-ui.input
                                                            type="text"
                                                            inputmode="numeric"
                                                            class="!w-14 px-1.5 text-right"
                                                            wire:model.live="businessUsagePercents.{{ $asset->id }}"
                                                        />
                                                        <span class="text-sm text-content-muted">{{ __('fixed_assets.units.percent') }}</span>
                                                    </div>
                                                @elseif ($currentYearDepreciationEntry !== null)
                                                    <span class="tabular-nums text-content-muted">{{ (int) round((float) $currentYearDepreciationEntry->business_usage_ratio * 100) }}{{ __('fixed_assets.units.percent') }}</span>
                                                @else
                                                    <span class="text-content-muted">-</span>
                                                @endif
                                            </td>
                                            <td class="py-2 pr-3 text-right align-middle tabular-nums text-content whitespace-nowrap">
                                                @if ($currentYearDepreciationEntry?->isUnposted())
                                                    {{ $currentYearDepreciationPreview !== null ? number_format($currentYearDepreciationPreview).' '.__('fixed_assets.units.yen') : '-' }}
                                                @elseif ($currentYearDepreciationEntry !== null && $isEditingPostedRatio)
                                                    {{ $currentYearDepreciationPreview !== null ? number_format($currentYearDepreciationPreview).' '.__('fixed_assets.units.yen') : '-' }}
                                                @elseif ($currentYearDepreciationEntry !== null)
                                                    {{ number_format((int) $currentYearDepreciationEntry->deductible_amount) }} {{ __('fixed_assets.units.yen') }}
                                                @else
                                                    -
                                                @endif
                                            </td>
                                            <td class="py-2 pr-3 text-right align-middle whitespace-nowrap">
                                                @if ($currentYearDepreciationEntry?->isUnposted())
                                                    <x-ui.button type="button" variant="primary" wire:click="postCurrentYearDepreciation({{ $asset->id }})">
                                                        <span wire:loading.remove wire:target="postCurrentYearDepreciation({{ $asset->id }})">
                                                            {{ $currentYearDepreciationPreview !== null
                                                                ? __('fixed_assets.list.depreciation.post_button', ['amount' => $this->japaneseAmountLabel($currentYearDepreciationPreview)])
                                                                : __('fixed_assets.list.depreciation.post_button_fallback') }}
                                                        </span>
                                                        <span wire:loading wire:target="postCurrentYearDepreciation({{ $asset->id }})">
                                                            {{ __('fixed_assets.list.depreciation.posting') }}
                                                        </span>
                                                    </x-ui.button>
                                                @elseif ($currentYearDepreciationEntry !== null && $isEditingPostedRatio)
                                                    <div class="flex justify-end gap-2">
                                                        <x-ui.button
                                                            type="button"
                                                            variant="primary"
                                                            wire:click="submitEditPostedCurrentYearDepreciation({{ $asset->id }})"
                                                            wire:loading.attr="disabled"
                                                        >
                                                            <span wire:loading.remove wire:target="submitEditPostedCurrentYearDepreciation({{ $asset->id }})">
                                                                {{ $currentYearDepreciationPreview !== null
                                                                    ? __('fixed_assets.list.depreciation.edit_submit', ['amount' => $this->japaneseAmountLabel($currentYearDepreciationPreview)])
                                                                    : __('fixed_assets.list.depreciation.edit_submit_fallback') }}
                                                            </span>
                                                            <span wire:loading wire:target="submitEditPostedCurrentYearDepreciation({{ $asset->id }})">
                                                                {{ __('fixed_assets.list.depreciation.updating') }}
                                                            </span>
                                                        </x-ui.button>
                                                        <x-ui.button
                                                            type="button"
                                                            variant="secondary"
                                                            wire:click="cancelEditPostedCurrentYearDepreciation"
                                                        >
                                                            {{ __('fixed_assets.list.depreciation.edit_cancel') }}
                                                        </x-ui.button>
                                                    </div>
                                                @elseif ($currentYearDepreciationEntry !== null)
                                                    <x-ui.button
                                                        type="button"
                                                        variant="secondary"
                                                        wire:click="startEditPostedCurrentYearDepreciation({{ $asset->id }})"
                                                    >
                                                        {{ __('fixed_assets.list.depreciation.edit_start') }}
                                                    </x-ui.button>
                                                @else
                                                    <span class="text-content-muted">-</span>
                                                @endif
                                            </td>
                                        @endif
                                        <td class="py-2 pr-3 text-right align-middle whitespace-nowrap">
                                            <div class="flex justify-end gap-2">
                                            @if ($this->assetIsEditable($asset))
                                                <button type="button"
                                                    wire:click="startEditAsset({{ $asset->id }})"
                                                    class="text-xs px-2 py-0.5 rounded-control bg-surface text-content border border-line hover:bg-surface-muted">
                                                    {{ __('fixed_assets.list.actions.edit') }}
                                                </button>
                                            @endif
                                            <button type="button"
                                                wire:click="toggleAssetSchedule({{ $asset->id }})"
                                                class="text-xs px-2 py-0.5 rounded-control bg-surface text-content border border-line hover:bg-surface-muted">
                                                {{ $isExpanded ? __('fixed_assets.list.actions.hide_detail') : __('fixed_assets.list.actions.show_detail') }}
                                            </button>
                                            </div>
                                        </td>
                                    </tr>
                                    @if ($isExpanded)
                                        <tr wire:key="fixed-asset-schedule-{{ $asset->id }}">
                                            <td colspan="9" class="py-3 pr-3">
                                                <div class="space-y-3">
                                                    <dl class="grid grid-cols-1 gap-3 rounded-card border border-line bg-surface-muted p-3 text-sm md:grid-cols-2">
                                                        <div class="flex gap-2">
                                                            <dt class="w-32 shrink-0 text-content-muted">{{ __('fixed_assets.list.details.category') }}</dt>
                                                            <dd class="text-content">{{ $asset->asset_category }}</dd>
                                                        </div>
                                                        @if (str_contains($asset->asset_category, '車'))
                                                            <div class="flex gap-2">
                                                                <dt class="w-32 shrink-0 text-content-muted">{{ __('fixed_assets.list.details.first_registration_date') }}</dt>
                                                                <dd class="tabular-nums text-content">{{ $asset->first_registration_date?->format('Y-m-d') ?? '-' }}</dd>
                                                            </div>
                                                        @endif
                                                        <div class="flex gap-2">
                                                            <dt class="w-32 shrink-0 text-content-muted">{{ __('fixed_assets.list.details.tax_type') }}</dt>
                                                            <dd class="text-content">{{ $this->assetTaxTypeLabel($asset) }}</dd>
                                                        </div>
                                                        <div class="flex gap-2">
                                                            <dt class="w-32 shrink-0 text-content-muted">{{ __('fixed_assets.list.details.description') }}</dt>
                                                            <dd class="text-content">{{ $this->assetAcquisitionDescription($asset) }}</dd>
                                                        </div>
                                                        <div class="flex gap-2 md:col-span-2">
                                                            <dt class="w-32 shrink-0 text-content-muted">{{ __('fixed_assets.list.details.payment_account') }}</dt>
                                                            <dd class="text-content">{{ $this->assetPaymentSourceName($asset) }}</dd>
                                                        </div>
                                                    </dl>

                                                <div class="inline-block rounded-card border border-line bg-surface-muted p-3">
                                                    <div class="mb-2 text-sm font-medium text-content">{{ __('fixed_assets.list.schedule.heading') }}</div>
                                                    @php $numericInputClasses = 'w-24 px-2 py-1 text-xs tabular-nums text-right bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-outer-spin-button]:m-0 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-inner-spin-button]:m-0'; @endphp
                                                    <table class="text-xs">
                                                        <thead class="text-left text-content-muted border-b border-line">
                                                            <tr>
                                                                <th class="py-1 px-3 font-medium">{{ __('fixed_assets.list.schedule.columns.year') }}</th>
                                                                <th class="py-1 px-3 font-medium text-right border-l-2 border-line">{{ __('fixed_assets.list.schedule.columns.calc_amount') }}</th>
                                                                <th class="py-1 px-3 font-medium text-right">{{ __('fixed_assets.list.schedule.columns.calc_ending') }}</th>
                                                                <th class="py-1 px-3 font-medium text-right border-l-2 border-line">{{ __('fixed_assets.list.schedule.columns.opening_balance') }}</th>
                                                                <th class="py-1 px-3 font-medium text-right">{{ __('fixed_assets.list.schedule.columns.ordinary_amount') }}</th>
                                                                <th class="py-1 px-3 font-medium text-right">{{ __('fixed_assets.list.schedule.columns.special_amount') }}</th>
                                                                <th class="py-1 px-3 font-medium text-right">{{ __('fixed_assets.list.schedule.columns.business_usage_percent') }}</th>
                                                                <th class="py-1 px-3 font-medium text-right">{{ __('fixed_assets.list.schedule.columns.deductible_amount') }}</th>
                                                                <th class="py-1 px-3 font-medium text-right">{{ __('fixed_assets.list.schedule.columns.ending_balance') }}</th>
                                                                <th class="py-1 px-3 font-medium"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-line">
                                                            <tr>
                                                                <td class="py-1 px-3 tabular-nums text-content-muted">{{ __('fixed_assets.list.schedule.acquisition_row', ['date' => $asset->acquisition_date?->format('Y-m-d')]) }}</td>
                                                                <td class="py-1 px-3 text-right tabular-nums text-content-muted border-l-2 border-line">-</td>
                                                                <td class="py-1 px-3 text-right tabular-nums text-content-muted">{{ number_format((int) $asset->acquisition_cost) }}</td>
                                                                <td class="py-1 px-3 text-right tabular-nums text-content-muted border-l-2 border-line">-</td>
                                                                <td class="py-1 px-3 text-right tabular-nums text-content-muted">-</td>
                                                                <td class="py-1 px-3 text-right tabular-nums text-content-muted">-</td>
                                                                <td class="py-1 px-3 text-right tabular-nums text-content-muted">-</td>
                                                                <td class="py-1 px-3 text-right tabular-nums text-content-muted">-</td>
                                                                <td class="py-1 px-3 text-right tabular-nums text-content-muted">{{ number_format((int) $asset->acquisition_cost) }}</td>
                                                                <td class="py-1 px-3"></td>
                                                            </tr>
                                                            @foreach ($this->assetSchedule($asset) as $row)
                                                                @php $isEditing = $editing_entry_id !== null && $row['entry_id'] === $editing_entry_id; @endphp
                                                                @if ($isEditing)
                                                                    <tr wire:key="schedule-row-{{ $asset->id }}-{{ $row['year'] }}-edit"
                                                                        x-data="{
                                                                            opening: Number(@js((int) ($edit_opening_balance ?? 0))),
                                                                            ordinary: Number(@js((int) ($edit_ordinary_amount ?? 0))),
                                                                            special: Number(@js((int) ($edit_special_amount ?? 0))),
                                                                            percent: Number(@js((int) ($edit_business_usage_percent ?? 0))),
                                                                            get total() { return (Number(this.ordinary) || 0) + (Number(this.special) || 0); },
                                                                            get deductible() { return Math.floor(this.total * (Number(this.percent) || 0) / 100); },
                                                                            get ending() { return (Number(this.opening) || 0) - this.total; },
                                                                        }"
                                                                        @class(['bg-status-warning' => $row['is_current']])>
                                                                        <td class="py-1 px-3 tabular-nums text-content">
                                                                            {{ __('fixed_assets.list.schedule.year_with_months', ['year' => $row['year'], 'months' => $row['months']]) }}
                                                                        </td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content border-l-2 border-line">{{ $row['calc_amount'] !== null ? number_format($row['calc_amount']) : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content-muted">{{ $row['calc_ending'] !== null ? number_format($row['calc_ending']) : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right border-l-2 border-line">
                                                                            <input type="number" min="0" wire:model.defer="edit_opening_balance" x-model.number="opening" class="{{ $numericInputClasses }}">
                                                                        </td>
                                                                        <td class="py-1 px-3 text-right">
                                                                            <input type="number" min="0" wire:model.defer="edit_ordinary_amount" x-model.number="ordinary" class="{{ $numericInputClasses }}">
                                                                        </td>
                                                                        <td class="py-1 px-3 text-right">
                                                                            <input type="number" min="0" wire:model.defer="edit_special_amount" x-model.number="special" class="{{ $numericInputClasses }}">
                                                                        </td>
                                                                        <td class="py-1 px-3 text-right">
                                                                            <input type="number" min="0" max="100" wire:model.defer="edit_business_usage_percent" x-model.number="percent" class="w-16 px-2 py-1 text-xs tabular-nums text-right bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-outer-spin-button]:m-0 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-inner-spin-button]:m-0">
                                                                        </td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content" x-text="deductible.toLocaleString()"></td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content-muted" x-text="ending.toLocaleString()"></td>
                                                                        <td class="py-1 px-3 text-right whitespace-nowrap">
                                                                            <button type="button" wire:click="submitEditEntry"
                                                                                class="text-xs px-2 py-0.5 rounded-control bg-action-primary text-action-primary-fg border border-transparent hover:opacity-90">
                                                                                {{ __('fixed_assets.list.schedule.edit.submit') }}
                                                                            </button>
                                                                            <button type="button" wire:click="cancelEditEntry"
                                                                                class="text-xs px-2 py-0.5 rounded-control bg-surface text-content border border-line hover:bg-surface-muted">
                                                                                {{ __('fixed_assets.list.schedule.edit.cancel') }}
                                                                            </button>
                                                                        </td>
                                                                    </tr>
                                                                    @if ($row['is_posted'])
                                                                        <tr wire:key="schedule-row-{{ $asset->id }}-{{ $row['year'] }}-posted-notice">
                                                                            <td colspan="10" class="py-1 px-3">
                                                                                <div class="text-xs text-status-warning-fg bg-status-warning border border-status-warning-border rounded-control px-2 py-1">
                                                                                    {{ __('fixed_assets.list.schedule.edit.posted_notice') }}
                                                                                </div>
                                                                            </td>
                                                                        </tr>
                                                                    @endif
                                                                    <tr wire:key="schedule-row-{{ $asset->id }}-{{ $row['year'] }}-errors">
                                                                        <td colspan="10" class="py-1 px-3">
                                                                            @error('edit_opening_balance')<div class="text-xs text-status-danger-fg">{{ $message }}</div>@enderror
                                                                            @error('edit_ordinary_amount')<div class="text-xs text-status-danger-fg">{{ $message }}</div>@enderror
                                                                            @error('edit_special_amount')<div class="text-xs text-status-danger-fg">{{ $message }}</div>@enderror
                                                                            @error('edit_business_usage_percent')<div class="text-xs text-status-danger-fg">{{ $message }}</div>@enderror
                                                                        </td>
                                                                    </tr>
                                                                @else
                                                                    <tr wire:key="schedule-row-{{ $asset->id }}-{{ $row['year'] }}" @class(['bg-status-warning' => $row['is_current']])>
                                                                        <td class="py-1 px-3 tabular-nums text-content">
                                                                            {{ __('fixed_assets.list.schedule.year_with_months', ['year' => $row['year'], 'months' => $row['months']]) }}
                                                                            @if ($row['is_manually_adjusted'])
                                                                                <span class="ml-1 text-[10px] px-1 py-0.5 rounded-control bg-status-info text-status-info-fg border border-status-info-border">{{ __('fixed_assets.list.schedule.manually_adjusted_badge') }}</span>
                                                                            @endif
                                                                            @if ($row['has_opening_balance_override'])
                                                                                <span class="ml-1 text-[10px] px-1 py-0.5 rounded-control bg-status-warning text-status-warning-fg border border-status-warning-border">{{ __('fixed_assets.list.schedule.opening_override_badge') }}</span>
                                                                            @endif
                                                                        </td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content border-l-2 border-line">{{ $row['calc_amount'] !== null ? number_format($row['calc_amount']) : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content-muted">{{ $row['calc_ending'] !== null ? number_format($row['calc_ending']) : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content border-l-2 border-line">{{ $row['actual_opening_balance'] !== null ? number_format($row['actual_opening_balance']) : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content">{{ $row['actual_ordinary_amount'] !== null ? number_format($row['actual_ordinary_amount']) : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content">{{ $row['actual_special_amount'] !== null ? number_format($row['actual_special_amount']) : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content-muted">{{ $row['actual_business_usage_percent'] !== null ? $row['actual_business_usage_percent'].'%' : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content">{{ $row['actual_deductible_amount'] !== null ? number_format($row['actual_deductible_amount']) : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right tabular-nums text-content-muted">{{ $row['actual_ending'] !== null ? number_format($row['actual_ending']) : '-' }}</td>
                                                                        <td class="py-1 px-3 text-right">
                                                                            @if ($row['is_editable'])
                                                                                <button type="button" wire:click="startEditEntry({{ $row['entry_id'] }})"
                                                                                    class="text-xs px-2 py-0.5 rounded-control bg-surface text-content border border-line hover:bg-surface-muted">
                                                                                    {{ __('fixed_assets.list.schedule.edit.start') }}
                                                                                </button>
                                                                            @endif
                                                                        </td>
                                                                    </tr>
                                                                @endif
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                                </tbody>
                            </table>
                    </x-ui.tab-panel>
                @endif
            </section>

            {{-- 登録 / 編集フォーム (子 Livewire コンポーネント) --}}
            @if ($editingAsset !== null)
                <div class="space-y-2">
                    <div class="flex justify-end">
                        <button type="button" wire:click="cancelEditAsset"
                            class="text-xs px-2 py-0.5 rounded-control bg-surface text-content border border-line hover:bg-surface-muted">
                            {{ __('fixed_assets.list.actions.cancel_edit') }}
                        </button>
                    </div>
                    <livewire:fixed-assets.registration-form :asset="$editingAsset" :key="'edit-'.$editingAsset->id" />
                </div>
            @else
                <livewire:fixed-assets.registration-form :key="'new'" />
            @endif
    </div>
</div>
