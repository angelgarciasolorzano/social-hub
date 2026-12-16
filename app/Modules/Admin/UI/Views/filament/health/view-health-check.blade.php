<?php declare(strict_types=1); ?>

{{--
    The detail page of one health check. The header comes ready from ViewHealthCheck::header(): the check's
    name, what it does, its status and since when, its last run and message. The measurements against their
    limits come from ViewHealthCheck::measurements() and the links from ViewHealthCheck::related(); the cards,
    chart and timeline are footer widgets. The severity and silence come from ManagesMonitoringTarget. The icon and the status badge are the Health page's own.
--}}

@php
    $header = $this->header();
    $measurements = $this->measurements();
    $related = $this->related();
    $targetSettings = $this->monitoringTargetSettings();
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <div class="flex flex-col gap-6">
            <div class="flex items-start gap-4">
                <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                    <x-filament-spatie-health::check-icon :name="$header['name']" class="[&_svg]:size-6 flex" />
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $header['label'] }}</h2>

                        @if ($header['status'] !== null)
                            <span class="filament-spatie-health"
                                ><x-filament-spatie-health::status-badge :status="$header['status']"
                            /></span>
                        @endif
                    </div>

                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                        <span class="sr-only">{{ __('admin/monitoring.health.detail.header.what_it_does') }}:</span>
                        {{ $header['description'] }}
                    </p>
                </div>
            </div>

            @if ($header['status'] === null)
                <p class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-clock" class="size-5 shrink-0" aria-hidden="true" />
                    {{ __('admin/monitoring.health.detail.empty') }}
                </p>
            @else
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/monitoring.health.detail.header.status') }}
                        </dt>
                        <dd class="mt-1 text-sm text-gray-950 dark:text-white">
                            {{ $header['summary'] ?? '—' }}
                            @if ($header['since'] !== null)
                                <span class="block text-xs text-gray-500 dark:text-gray-400">
                                    {{ __('admin/monitoring.health.detail.header.since', ['time' => $header['since']]) }}
                                </span>
                            @endif
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/monitoring.health.detail.header.last_run') }}
                        </dt>
                        <dd class="mt-1 text-sm text-gray-950 dark:text-white">
                            {{ $header['lastRunAt'] }}
                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $header['lastRunAgo'] }}</span>
                        </dd>
                    </div>

                    @if ($header['message'] !== null)
                        <div>
                            <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                                {{ __('admin/monitoring.health.detail.header.message') }}
                            </dt>
                            <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $header['message'] }}</dd>
                        </div>
                    @endif
                </dl>
            @endif
        </div>
    </x-filament::section>

    @if ($targetSettings !== null)
        @include('admin::filament.monitoring.target-settings', ['settings' => $targetSettings])
    @endif

    @if ($measurements !== [])
        <x-filament::section icon="heroicon-o-scale" icon-color="gray" compact>
            <x-slot name="heading">{{ __('admin/monitoring.health.detail.measurements.heading') }}</x-slot>

            <ul class="flex flex-col gap-4">
                @foreach ($measurements as $measurement)
                    <li>
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <p class="text-sm font-medium text-gray-700 dark:text-gray-200">
                                {{ $measurement['label'] }}
                            </p>
                            <p @class([
                                'text-sm font-semibold',
                                'text-danger-600 dark:text-danger-400' => $measurement['color'] === 'danger',
                                'text-warning-600 dark:text-warning-400' => $measurement['color'] === 'warning',
                                'text-gray-950 dark:text-white' => $measurement['color'] === 'primary',
                            ])>
                                {{ $measurement['value'] }}
                            </p>
                        </div>

                        @if ($measurement['usedPercentage'] !== null)
                            <div
                                class="mt-2 h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10"
                                aria-hidden="true"
                            >
                                <div
                                    @class([
                                        'h-full rounded-full',
                                        'bg-danger-500' => $measurement['color'] === 'danger',
                                        'bg-warning-500' => $measurement['color'] === 'warning',
                                        'bg-primary-500' => $measurement['color'] === 'primary',
                                    ])
                                    style="width: {{ number_format($measurement['usedPercentage'], 1, '.', '') }}%"
                                ></div>
                            </div>
                        @endif

                        <p class="mt-1 flex flex-wrap gap-x-4 text-xs text-gray-500 dark:text-gray-400">
                            @if ($measurement['warningAt'] !== null)
                                <span>{{ __('admin/monitoring.health.detail.measurements.warning_at', ['value' => $measurement['warningAt']]) }}</span>
                            @endif

                            @if ($measurement['failureAt'] !== null)
                                <span>{{ __('admin/monitoring.health.detail.measurements.failure_at', ['value' => $measurement['failureAt']]) }}</span>
                            @endif

                            @if ($measurement['warningAt'] === null && $measurement['failureAt'] === null)
                                <span>{{ __('admin/monitoring.health.detail.measurements.no_limit') }}</span>
                            @endif
                        </p>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    @if ($related !== [])
        <x-filament::section icon="heroicon-o-link" icon-color="gray" compact>
            <x-slot name="heading">{{ __('admin/monitoring.health.detail.related.heading') }}</x-slot>

            <ul class="flex flex-wrap gap-x-6 gap-y-2">
                @foreach ($related as $link)
                    <li>
                        <x-filament::link
                            :href="$link['url']"
                            :icon="$link['icon']"
                        >{{ $link['label'] }}</x-filament::link>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>
