<?php declare(strict_types=1); ?>

{{--
    The detail page of one health check. The status, what the check does, its last run, its related pages and its
    problem go in one header; the data comes ready from ViewHealthCheck::header() and related(). The incident of the
    problem is linked next to it, so the notices under the header only show the other ones. The measurements against
    their limits come from ViewHealthCheck::measurements(); the cards, chart and timeline are footer widgets. The
    severity and silence come from ManagesMonitoringTarget.
--}}

@php
    $header = $this->header();
    $measurements = $this->measurements();
    $related = $this->related();
    $targetSettings = $this->monitoringTargetSettings();
    $problemIncident = null;

    if ($header['problem'] !== null && $targetSettings !== null) {
        $problemIncident = collect($targetSettings['activeIncidents'])->firstWhere('isFailure', true);
        $targetSettings['activeIncidents'] = array_filter($targetSettings['activeIncidents'], fn (array $incident): bool => $incident !== $problemIncident);
    }
@endphp

<x-filament-panels::page>
    <x-admin::monitoring.status-header
        :icon="$header['icon']"
        :status="$header['status']"
        :description="$header['description']"
        :problem="$header['problem']"
    >
        <p class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-500 dark:text-gray-400">
            @if ($header['lastRun'] === null)
                <span>{{ __('admin/health.detail.empty') }}</span>
            @else
                @if ($header['since'] !== null)
                    <span>{{ __('admin/health.detail.header.since', ['time' => $header['since']]) }}</span>
                @endif

                <span>{{ __('admin/health.detail.header.last_run') }}: {{ $header['lastRun'] }}</span>
            @endif
        </p>

        @foreach ($related as $link)
            <x-filament::link :href="$link['url']" :icon="$link['icon']">{{ $link['label'] }}</x-filament::link>
        @endforeach

        <x-slot:action>
            @if ($problemIncident !== null)
                <x-filament::link :href="$problemIncident['url']" icon="heroicon-m-arrow-right" icon-position="after">
                    {{ __('admin/health.detail.problem.open_incident') }}
                </x-filament::link>
            @endif

            @if ($this->runChecksAction->isVisible())
                {{ $this->runChecksAction }}
            @endif
        </x-slot:action>
    </x-admin::monitoring.status-header>

    @if ($targetSettings !== null)
        @include('admin::filament.monitoring.target-settings', ['settings' => $targetSettings])
    @endif

    @if ($measurements !== [])
        <x-filament::section icon="heroicon-o-scale" icon-color="gray" compact>
            <x-slot name="heading">{{ __('admin/health.detail.measurements.heading') }}</x-slot>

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
                                <span>{{ __('admin/health.detail.measurements.warning_at', ['value' => $measurement['warningAt']]) }}</span>
                            @endif

                            @if ($measurement['failureAt'] !== null)
                                <span>{{ __('admin/health.detail.measurements.failure_at', ['value' => $measurement['failureAt']]) }}</span>
                            @endif

                            @if ($measurement['warningAt'] === null && $measurement['failureAt'] === null)
                                <span>{{ __('admin/health.detail.measurements.no_limit') }}</span>
                            @endif
                        </p>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>
