<?php declare(strict_types=1); ?>

{{--
    The detail page of one health check. What the check does goes under the title (ViewHealthCheck::getSubheading()).
    The status, its last run, its related pages and its
    problem go in one header; the data comes ready from ViewHealthCheck::header() and related(). The incident of the
    problem is linked next to it, so the notices under the header only show the other ones. The gauges of the
    measurements come from ViewHealthCheck::gauges(); the chart, uptime and status changes are footer widgets. The
    severity and silence come from ManagesMonitoringTarget.
--}}

@php
    $header = $this->header();
    $gauges = $this->gauges();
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

    @if ($gauges !== [])
        <x-filament::section icon="heroicon-o-scale" icon-color="primary">
            <x-slot name="heading">{{ __('admin/health.detail.gauges.heading') }}</x-slot>
            <x-slot name="description">{{ __('admin/health.detail.gauges.description') }}</x-slot>

            <div @class(['grid grid-cols-1 gap-x-8 gap-y-6', 'lg:grid-cols-2' => count($gauges) > 1])>
                @foreach ($gauges as $gauge)
                    <x-admin::monitoring.gauge
                        :label="$gauge['label']"
                        :current="$gauge['current']"
                        :limit="$gauge['limit']"
                        :warning="$gauge['warning']"
                        :projection="$gauge['projection']"
                        :tone="$gauge['tone']"
                    />
                @endforeach
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
