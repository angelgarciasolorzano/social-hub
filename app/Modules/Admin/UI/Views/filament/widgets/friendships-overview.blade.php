<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Widgets\FriendshipsOverviewWidget')

@php
    /** @var FriendshipsOverviewWidget $this */
    $metrics = $this->getMetrics();
    $trendViewBox = $this->getTrendViewBox();
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-user-group" icon-color="primary">
        <x-slot name="heading">{{ __('admin/dashboard.friendships_overview.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/dashboard.friendships_overview.description') }}</x-slot>

        <ul class="space-y-3">
            @foreach ($metrics as $metric)
                <li
                    class="flex items-center gap-3 rounded-xl bg-gray-50 p-3 dark:bg-white/5"
                    wire:key="friendships-metric-{{ $metric['key'] }}"
                >
                    <div class="{{ $metric['tileClasses'] }} flex size-10 shrink-0 items-center justify-center rounded-lg">
                        <x-filament::icon :icon="$metric['icon']" class="size-5" aria-hidden="true" />
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $metric['label'] }}</p>

                        <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $metric['hint'] }}</p>
                    </div>

                    @if ($metric['trendPoints'] !== null)
                        <svg
                            viewBox="{{ $trendViewBox }}"
                            preserveAspectRatio="none"
                            class="{{ $metric['lineClasses'] }} h-8 w-16 shrink-0"
                            role="img"
                            aria-label="{{ __('admin/dashboard.friendships_overview.trend') }}"
                        >
                            <polyline
                                points="{{ $metric['trendPoints'] }}"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                vector-effect="non-scaling-stroke"
                            />
                        </svg>
                    @endif

                    <p class="shrink-0 text-2xl font-semibold text-gray-950 tabular-nums dark:text-white">
                        {{ $metric['formattedValue'] }}
                    </p>
                </li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
