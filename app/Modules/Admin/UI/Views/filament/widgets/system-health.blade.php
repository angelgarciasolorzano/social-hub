<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Widgets\SystemHealthWidget')

{{--
    The state of the system on the dashboard: the overall status of the latest health check run and when it ran, the
    uptime of 24 hours and 7 days, and one bar per hour, with links to Health and Scheduled tasks. Before the first
    run it shows its empty state.
--}}

@php
    /** @var SystemHealthWidget $this */
    $healthChecks = $this->getHealthChecks();
    $uptime = $healthChecks === null ? null : $this->getUptime();
    $overallIcons = [
        SystemHealthWidget::STATUS_OK => ['heroicon-o-check-circle', 'text-success-600 dark:text-success-400 bg-success-50 dark:bg-success-400/10'],
        SystemHealthWidget::STATUS_WARNING => ['heroicon-o-exclamation-triangle', 'text-warning-600 dark:text-warning-400 bg-warning-50 dark:bg-warning-400/10'],
        SystemHealthWidget::STATUS_FAILED => ['heroicon-o-x-circle', 'text-danger-600 dark:text-danger-400 bg-danger-50 dark:bg-danger-400/10'],
    ];
    $barTones = [
        'success' => 'bg-success-500',
        'warning' => 'bg-warning-500',
        'danger' => 'bg-danger-500',
        'gray' => 'bg-gray-200 dark:bg-white/10',
    ];
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-heart" icon-color="primary">
        <x-slot name="heading">{{ __('admin/dashboard.system_health.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/dashboard.system_health.description') }}</x-slot>

        <div class="space-y-4">
            @if ($healthChecks === null || $uptime === null)
                <div data-system-health-empty class="flex flex-col items-center gap-2 py-4 text-center">
                    <x-filament::icon
                        icon="heroicon-o-heart"
                        class="size-8 text-gray-400 dark:text-gray-500"
                        aria-hidden="true"
                    />

                    <p class="text-sm font-semibold text-gray-950 dark:text-white">
                        {{ __('admin/dashboard.system_health.empty_heading') }}
                    </p>

                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ __('admin/dashboard.system_health.empty_description') }}
                    </p>
                </div>
            @else
                @php
                    [$overallIcon, $overallClasses] = $overallIcons[$healthChecks['overall']];
                @endphp

                <div data-system-health-overall class="flex items-center gap-3">
                    <div class="{{ $overallClasses }} flex size-9 shrink-0 items-center justify-center rounded-full">
                        <x-filament::icon :icon="$overallIcon" class="size-5" aria-hidden="true" />
                    </div>

                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">
                            {{ __('admin/dashboard.system_health.overall.'.$healthChecks['overall']) }}
                        </p>

                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            <time
                                datetime="{{ $healthChecks['checkedAt']->toIso8601String() }}"
                                title="{{ $healthChecks['checkedAt']->isoFormat('LLL') }}"
                            >
                                {{ __('admin/dashboard.system_health.last_checked', ['time' => $healthChecks['checkedAt']->diffForHumans()]) }}
                            </time>
                        </p>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div data-system-health-uptime class="rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('admin/dashboard.system_health.uptime') }}
                        </p>

                        <p class="text-xl font-semibold text-gray-950 dark:text-white">
                            {{ $uptime['last24Hours'] ?? __('admin/dashboard.system_health.no_runs') }}
                        </p>

                        @if ($uptime['last7Days'] !== null)
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $uptime['last7Days'] }}</p>
                        @endif
                    </div>

                    <div data-system-health-hourly class="rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('admin/dashboard.system_health.hourly') }}
                        </p>

                        <div class="mt-2 flex h-8 items-end gap-0.5">
                            @foreach ($uptime['bars'] as $bar)
                                <span
                                    data-system-health-bar="{{ $bar['tone'] }}"
                                    title="{{ $bar['label'] }}"
                                    aria-label="{{ $bar['label'] }}"
                                    role="img"
                                    class="{{ $barTones[$bar['tone']] }} min-w-0 flex-1 rounded-sm"
                                    style="height: {{ $bar['height'] }}%"
                                ></span>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap gap-x-4 gap-y-2">
                <x-filament::link
                    :href="$this->getHealthUrl()"
                    size="sm"
                    icon="heroicon-m-arrow-right"
                    icon-position="after"
                >
                    {{ __('admin/dashboard.system_health.actions.health') }}
                </x-filament::link>

                @if ($uptime !== null)
                    <x-filament::link
                        :href="$this->getScheduledTasksUrl()"
                        size="sm"
                        icon="heroicon-m-arrow-right"
                        icon-position="after"
                    >
                        {{ __('admin/dashboard.system_health.actions.scheduled_tasks') }}
                    </x-filament::link>
                @endif
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
