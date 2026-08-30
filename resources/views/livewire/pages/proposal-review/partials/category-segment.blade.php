@php
    $readonly = (bool) ($readonly ?? false);
    $segmentClass = $readonly ? 'pointer-events-none' : null;
@endphp

<div class="space-y-2">
    @isset($lineOrder)
        <div class="text-xs font-semibold text-content-muted">
            #{{ $lineOrder }}
        </div>
    @endisset

    <x-ui.option-group
        variant="segmented"
        :options="$options"
        :selected="$selected"
        :wire-set="$readonly ? null : $wireSet"
        :class="$segmentClass" />
</div>
