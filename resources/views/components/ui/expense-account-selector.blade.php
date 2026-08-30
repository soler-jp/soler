@props([
    'standard' => [],
    'expanded' => [],
    'unclassified' => [],
    'selected' => null,
    'wireSet' => null,
    'showExpanded' => false,
    'toggleAction' => null,
])

@php
    $chipBaseClass = 'px-3 py-1.5 text-sm font-medium rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus';
    $chipSelectedClass = 'bg-action-primary text-action-primary-fg border-transparent font-semibold';
    $chipUnselectedClass = 'bg-surface text-content border-line hover:bg-surface-muted';

    $hasExpanded = collect($expanded)->isNotEmpty();
    $hasUnclassified = collect($unclassified)->isNotEmpty();

    $renderChip = function ($subAccount, bool $italic = false) use ($selected, $wireSet, $chipBaseClass, $chipSelectedClass, $chipUnselectedClass) {
        $isSelected = $selected !== null && (int) $selected === (int) $subAccount->id;
        $click = $wireSet !== null
            ? "\$set('".$wireSet."', ".json_encode($subAccount->id).")"
            : null;

        return [
            'id' => $subAccount->id,
            'label' => $subAccount->displayName(),
            'isSelected' => $isSelected,
            'click' => $click,
            'italic' => $italic,
        ];
    };
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2']) }}>
    @foreach ($standard as $subAccount)
        @php($chip = $renderChip($subAccount))
        <button type="button"
            @if ($chip['click']) wire:click="{{ $chip['click'] }}" @endif
            @class([$chipBaseClass, $chipSelectedClass => $chip['isSelected'], $chipUnselectedClass => ! $chip['isSelected']])>
            {{ $chip['label'] }}
        </button>
    @endforeach

    @if ($showExpanded)
        @foreach ($expanded as $subAccount)
            @php($chip = $renderChip($subAccount))
            <button type="button"
                @if ($chip['click']) wire:click="{{ $chip['click'] }}" @endif
                @class([$chipBaseClass, $chipSelectedClass => $chip['isSelected'], $chipUnselectedClass => ! $chip['isSelected']])>
                {{ $chip['label'] }}
            </button>
        @endforeach
    @endif

    @if ($hasUnclassified)
        <span class="text-content-muted text-base select-none px-1" aria-hidden="true">|</span>

        @foreach ($unclassified as $subAccount)
            @php($chip = $renderChip($subAccount, italic: true))
            <button type="button"
                @if ($chip['click']) wire:click="{{ $chip['click'] }}" @endif
                @class([$chipBaseClass, $chipSelectedClass => $chip['isSelected'], $chipUnselectedClass => ! $chip['isSelected']])>
                <span class="italic">{{ $chip['label'] }}</span>
            </button>
        @endforeach
    @endif

    @if ($hasExpanded && $toggleAction !== null)
        <button type="button" wire:click="{{ $toggleAction }}"
            class="ml-1 text-sm text-link hover:underline">
            {{ $showExpanded
                ? __('transactions.expense_form.actions.show_less')
                : __('transactions.expense_form.actions.show_more') }}
        </button>
    @endif
</div>
