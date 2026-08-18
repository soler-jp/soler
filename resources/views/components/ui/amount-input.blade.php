@props(['type' => 'text'])

<x-ui.input
    {{ $attributes->class('tabular-nums text-right') }}
    :type="$type"
    autocomplete="off"
    inputmode="numeric"
    pattern="\d*"
    x-data="{
        sanitize(value) {
            return String(value ?? '').replace(/[^\d]/g, '');
        },
        format() {
            const sanitized = this.sanitize($el.value);

            $el.value = sanitized === ''
                ? ''
                : new Intl.NumberFormat('ja-JP').format(Number(sanitized));
        },
        unformat() {
            $el.value = this.sanitize($el.value);
        },
        handleInput() {
            $el.value = this.sanitize($el.value);
        },
    }"
    x-init="format()"
    x-on:focus="unformat()"
    x-on:blur="format()"
    x-on:input.capture="handleInput()" />
