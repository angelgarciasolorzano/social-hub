<?php declare(strict_types=1); ?>

@php
    /** @var \App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget $this */
    $indicators = $this->getIndicators();
    $trendViewBox = $this->getTrendViewBox();
    $toneClasses = \App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget::TONE_CLASSES;
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-chart-bar" icon-color="primary">
        <x-slot name="heading">{{ __('admin/dashboard.key_indicators.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/dashboard.key_indicators.description') }}</x-slot>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($indicators as $indicator)
                @php
                    $footerClasses = $toneClasses[$indicator['footer']['tone']];
                @endphp

                <{{ $indicator['url'] !== null ? 'a' : 'div' }}
                    @if ($indicator['url'] !== null)
                        href="{{ $indicator['url'] }}"
                    @endif
                    wire:key="key-indicator-{{ $indicator['key'] }}"
                    @class([
                        'flex flex-col gap-4 rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10',
                        'hover:ring-primary-500/50 dark:hover:ring-primary-400/40 transition' => $indicator['url'] !== null,
                    ])
                >
                    <div class="flex items-center gap-3">
                        <div class="bg-primary-50 text-primary-600 dark:bg-primary-400/10 dark:text-primary-400 flex size-10 shrink-0 items-center justify-center rounded-lg">
                            <x-filament::icon :icon="$indicator['icon']" class="size-5" aria-hidden="true" />
                        </div>

                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-gray-950 dark:text-white">
                                {{ $indicator['label'] }}
                            </p>

                            <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $indicator['caption'] }}</p>
                        </div>
                    </div>

                    <div class="flex h-10 items-end justify-between gap-3">
                        <p class="truncate text-3xl font-semibold text-gray-950 tabular-nums dark:text-white">
                            {{ $indicator['value'] }}
                        </p>

                        @if ($indicator['trendPoints'] !== null)
                            <svg
                                viewBox="{{ $trendViewBox }}"
                                preserveAspectRatio="none"
                                class="text-primary-500 dark:text-primary-400 h-10 w-24 shrink-0"
                                role="img"
                                aria-label="{{ __('admin/dashboard.key_indicators.trend') }}"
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

                    <div class="flex items-center gap-1.5 border-t border-gray-200 pt-3 text-xs dark:border-white/10">
                        @if ($indicator['footer']['icon'] !== null)
                            <x-filament::icon
                                :icon="$indicator['footer']['icon']"
                                :class="'size-4 shrink-0 '.$footerClasses['text']"
                                aria-hidden="true"
                            />
                        @else
                            <span
                                @class(['size-2 shrink-0 rounded-full', $footerClasses['dot']])
                                aria-hidden="true"
                            ></span>
                        @endif

                        <span @class(['truncate font-medium', $footerClasses['text']])>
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
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
