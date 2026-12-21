<?php declare(strict_types=1); ?>

{{--
    One indicator card of the dashboard style: an icon tile, the label and caption, the value, an optional trend line
    and a footer with a status and an optional action. The card is a link when the indicator has a URL. No text is cut:
    it wraps, and a long value, such as a relative time, uses a smaller size than a number. The icon goes above the
    label when the card is narrow, and the card takes three rows of its parent grid, so the labels, values and footers
    of the cards in one row line up.

    @param  array  $indicator  An indicator with the `Indicator` shape documented on KeyIndicatorsWidget.
    @param  string  $trendViewBox  The view box of the trend line's drawing area.
    @param  string  $trendLabel  The accessible name of the trend line.
--}}

@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')

@php
    $footerClasses = KeyIndicatorsWidget::TONE_CLASSES[$indicator['footer']['tone']];
    $isLongValue = mb_strlen($indicator['value']) > 8;
@endphp

<{{ $indicator['url'] !== null ? 'a' : 'div' }}
    @if ($indicator['url'] !== null)
        href="{{ $indicator['url'] }}"
    @endif
    wire:key="indicator-card-{{ $indicator['key'] }}"
    @class([
        'row-span-3 grid grid-cols-1 grid-rows-subgrid gap-4 rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10',
        'hover:ring-primary-500/50 dark:hover:ring-primary-400/40 transition' => $indicator['url'] !== null,
    ])
>
    <div class="@container">
        <div class="flex flex-col items-start gap-3 @min-[13rem]:flex-row">
            <div class="bg-primary-50 text-primary-600 dark:bg-primary-400/10 dark:text-primary-400 flex size-10 shrink-0 items-center justify-center rounded-lg">
                <x-filament::icon :icon="$indicator['icon']" class="size-5" aria-hidden="true" />
            </div>

            <div class="max-w-full min-w-0">
                <p class="text-sm font-medium wrap-break-word text-gray-950 dark:text-white">
                    {{ $indicator['label'] }}
                </p>

                <p class="text-xs wrap-break-word text-gray-500 dark:text-gray-400">{{ $indicator['caption'] }}</p>
            </div>
        </div>
    </div>

    <div class="flex min-h-10 items-end justify-between gap-3">
        <p @class([
            'min-w-0 font-semibold wrap-anywhere text-gray-950 tabular-nums dark:text-white',
            'text-3xl' => ! $isLongValue,
            'text-xl' => $isLongValue,
        ])>
            {{ $indicator['value'] }}
        </p>

        @if ($indicator['trendPoints'] !== null)
            <svg
                viewBox="{{ $trendViewBox }}"
                preserveAspectRatio="none"
                class="text-primary-500 dark:text-primary-400 h-10 w-24 min-w-12 shrink-[999]"
                role="img"
                aria-label="{{ $trendLabel }}"
            >
                <polyline
                    points="{{ $indicator['trendPoints'] }}"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    vector-effect="non-scaling-stroke"
                />
            </svg>
        @endif
    </div>

    <div class="flex flex-wrap items-start gap-x-1.5 gap-y-1 border-t border-gray-200 pt-3 text-xs dark:border-white/10">
        @if ($indicator['footer']['icon'] !== null)
            <x-filament::icon
                :icon="$indicator['footer']['icon']"
                :class="'size-4 shrink-0 '.$footerClasses['text']"
                aria-hidden="true"
            />
        @else
            <span @class(['mt-1 size-2 shrink-0 rounded-full', $footerClasses['dot']]) aria-hidden="true"></span>
        @endif

        <span @class(['min-w-0 flex-1 font-medium wrap-anywhere', $footerClasses['text']])>
            {{ $indicator['footer']['text'] }}
        </span>

        @if ($indicator['actionLabel'] !== null)
            <span class="text-primary-600 dark:text-primary-400 ms-auto inline-flex shrink-0 items-center gap-1 font-medium">
                {{ $indicator['actionLabel'] }}
                <x-filament::icon icon="heroicon-m-arrow-right" class="size-3.5" aria-hidden="true" />
            </span>
        @endif
    </div>
</{{ $indicator['url'] !== null ? 'a' : 'div' }}>
