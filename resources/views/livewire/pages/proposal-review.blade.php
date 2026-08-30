@php
    $sourceBadgeClasses = 'inline-flex items-center rounded-badge border border-line bg-surface-muted px-2 py-0.5 text-[10px] font-medium text-content-muted';
    $toggleLabelClasses = 'inline-flex items-center gap-1 text-[11px] text-content-muted';
    $inputClasses = 'w-full rounded-control border border-line bg-surface px-2 py-1 text-xs text-content disabled:bg-surface-muted disabled:text-content-muted';
    $sectionLabelClasses = 'text-[11px] font-semibold text-content-muted';
@endphp

<tbody class="align-top">
    @if ($isRevenueProposal && $revenueJournalContext['enabled'])
        @include('livewire.pages.proposal-review.revenue-row')
    @elseif ($standardSimpleReviewContext['enabled'])
        @include('livewire.pages.proposal-review.standard-simple-row')
    @else
        @include('livewire.pages.proposal-review.standard-row')
    @endif

    @if ($errorMessage)
        <tr class="border-b border-line bg-status-danger">
            <td colspan="7" class="px-4 py-3 text-sm text-status-danger-fg">
                {{ $errorMessage }}
            </td>
        </tr>
    @endif

    @if ($flashMessage)
        <tr class="border-b border-line bg-status-success">
            <td colspan="7" class="px-4 py-3 text-sm text-status-success-fg">
                {{ $flashMessage }}
            </td>
        </tr>
    @endif
</tbody>
