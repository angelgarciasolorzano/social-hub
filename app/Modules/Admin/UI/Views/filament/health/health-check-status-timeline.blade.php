<?php declare(strict_types=1); ?>

{{--
    The status changes of a health check over the last 7 days, newest first. The entries come ready from
    HealthCheckStatusTimeline::getEntries(); the badge is the Health page's own, inside the plugin's container so it
    takes its colors. Messages are printed escaped.
--}}

@use('App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckStatusTimeline')

@php
    /** @var HealthCheckStatusTimeline $this */
    $entries = $this->getEntries();
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-clock" icon-color="gray">
        <x-slot name="heading">{{ __('admin/monitoring.health.detail.timeline.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/monitoring.health.detail.timeline.description') }}</x-slot>

        @if ($entries === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ __('admin/monitoring.health.detail.timeline.empty') }}
            </p>
        @else
            <ol class="filament-spatie-health relative flex flex-col gap-5 border-s border-gray-200 ps-5 dark:border-white/10">
                @foreach ($entries as $entry)
                    <li class="relative">
                        <span
                            class="absolute -start-[1.6875rem] top-1.5 size-3 rounded-full border-2 border-white bg-gray-300 dark:border-gray-900 dark:bg-gray-600"
                            aria-hidden="true"
                        ></span>

                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <x-filament-spatie-health::status-badge :status="$entry['status']" />

                            <span class="text-sm text-gray-950 dark:text-white">{{ $entry['startedAt'] }}</span>

                            <span class="text-xs text-gray-500 dark:text-gray-400">
                                @if ($entry['duration'] === null)
                                    {{ __('admin/monitoring.health.detail.timeline.ongoing') }} ·
                                    {{ __('admin/monitoring.health.detail.header.since', ['time' => $entry['startedAgo']]) }}
                                @else
                                    {{ __('admin/monitoring.health.detail.timeline.lasted', ['duration' => $entry['duration']]) }}
                                @endif
                            </span>
                        </div>

                        @if ($entry['message'] !== null)
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $entry['message'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
