@php
    /** @var \App\Models\SandboxSession|null $sandboxSession */
    $sandboxSession = $sandboxSession ?? request()->attributes->get('sandboxSession');
@endphp

@if ($sandboxSession instanceof \App\Models\SandboxSession)
    @php
        $remainingSeconds = $sandboxSession->remainingSeconds();
        $remainingMinutesTotal = (int) ceil($remainingSeconds / 60);
        $remainingHours = intdiv($remainingMinutesTotal, 60);
        $remainingMinutes = $remainingMinutesTotal % 60;
    @endphp

    <div class="border-b border-status-warning-border bg-status-warning">
        <div class="mx-auto flex w-full max-w-7xl flex-col gap-2 px-4 py-3 text-sm text-status-warning-fg sm:px-6 lg:px-8">
            <div class="flex flex-col gap-1">
                <p class="font-semibold">{{ __('sandbox.banner.remaining_time', ['hours' => $remainingHours, 'minutes' => $remainingMinutes]) }}</p>
                <p>{{ __('sandbox.banner.notice') }}</p>
            </div>
        </div>
    </div>
@endif
