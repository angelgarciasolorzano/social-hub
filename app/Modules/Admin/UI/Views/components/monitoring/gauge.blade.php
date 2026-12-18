<?php declare(strict_types=1); ?>

{{--
    How close a value is to its limit: a bar whose end is the limit, with a lighter part up to the projected value, and
    the same figures as text. Without a limit there is no scale, so only the text is shown. A value over the limit
    fills the bar and says so.

    @param  string  $label  What is measured.
    @param  array{number: int|float, text: string}  $current
    @param  array{number: int|float, text: string}|null  $limit
    @param  array{text: string, number?: int|float|null}|null  $projection  Without a number it is only a text, such as when the limit will be reached.
    @param  'primary'|'success'|'warning'|'danger'|'gray'  $tone  Over the limit it is always danger.
--}}

@props(['label', 'current', 'limit' => null, 'projection' => null, 'tone' => 'primary'])

@php
    $barClasses = [
        'primary' => 'bg-primary-500',
        'success' => 'bg-success-500',
        'warning' => 'bg-warning-500',
        'danger' => 'bg-danger-500',
        'gray' => 'bg-gray-400 dark:bg-gray-500',
    ];

    $isOverLimit = $limit !== null && $current['number'] > $limit['number'];
    $barClass = $barClasses[$isOverLimit ? 'danger' : $tone];
    $overLimitText = __('admin/monitoring.components.gauge.over_limit');
    $hasScale = $limit !== null && $limit['number'] > 0;
    $percentage = static fn (int|float $number): string => number_format(min(100, max(0, $number / $limit['number'] * 100)), 1, '.', '');

    $facts = array_filter([
        __('admin/monitoring.components.gauge.current') => $current['text'],
        __('admin/monitoring.components.gauge.limit') => $limit['text'] ?? null,
        __('admin/monitoring.components.gauge.projection') => $projection['text'] ?? null,
    ], static fn (?string $text): bool => $text !== null);
@endphp

<div {{ $attributes->class('flex flex-col gap-2') }}>
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $label }}</p>

        @if ($isOverLimit)
            <p class="text-danger-600 dark:text-danger-400 flex items-center gap-1 text-xs font-semibold">
                <x-filament::icon icon="heroicon-m-exclamation-triangle" class="size-4 shrink-0" aria-hidden="true" />
                {{ $overLimitText }}
            </p>
        @endif
    </div>

    @if ($hasScale)
        <div
            role="meter"
            aria-label="{{ $label }}"
            aria-valuemin="0"
            aria-valuemax="{{ $limit['number'] }}"
            aria-valuenow="{{ min($limit['number'], max(0, $current['number'])) }}"
            aria-valuetext="{{ $isOverLimit ? $current['text'].'. '.$overLimitText : $current['text'] }}"
            class="relative h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-white/10"
        >
            @if (($projection['number'] ?? null) !== null && $projection['number'] > $current['number'])
                <div
                    class="{{ $barClass }} absolute inset-y-0 start-0 rounded-full opacity-40"
                    style="width: {{ $percentage($projection['number']) }}%"
                ></div>
            @endif

            <div
                class="{{ $barClass }} absolute inset-y-0 start-0 rounded-full"
                style="width: {{ $percentage($current['number']) }}%"
            ></div>
        </div>
    @endif

    <dl class="flex flex-wrap gap-x-4 gap-y-1 text-xs">
        @foreach ($facts as $factLabel => $fact)
            <div class="flex items-center gap-1">
                <dt class="text-gray-500 dark:text-gray-400">{{ $factLabel }}</dt>
                <dd class="font-medium text-gray-700 tabular-nums dark:text-gray-200">{{ $fact }}</dd>
            </div>
        @endforeach
    </dl>
</div>
