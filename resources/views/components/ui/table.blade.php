<div {{ $attributes->merge(['class' => 'overflow-x-auto']) }}>
    <table class="w-auto min-w-max table-auto text-sm">
        {{ $slot }}
    </table>
</div>
