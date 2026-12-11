<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Widgets\SystemHealthWidget')
@use('Illuminate\Support\Number')

@php
    /** @var SystemHealthWidget $this */
    $healthChecks = $this->getHealthChecks();
    $scheduledTaskProblemCount = $this->getScheduledTaskProblemCount();
    $overallIcons = [
        SystemHealthWidget::STATUS_OK => ['heroicon-o-check-circle', 'text-success-600 dark:text-success-400 bg-success-50 dark:bg-success-400/10'],
        SystemHealthWidget::STATUS_WARNING => ['heroicon-o-exclamation-triangle', 'text-warning-600 dark:text-warning-400 bg-warning-50 dark:bg-warning-400/10'],
        SystemHealthWidget::STATUS_FAILED => ['heroicon-o-x-circle', 'text-danger-600 dark:text-danger-400 bg-danger-50 dark:bg-danger-400/10'],
    ];
    $statusClasses = [
        SystemHealthWidget::STATUS_OK => 'text-success-600 dark:text-success-400',
        SystemHealthWidget::STATUS_WARNING => 'text-warning-600 dark:text-warning-400',
        SystemHealthWidget::STATUS_FAILED => 'text-danger-600 dark:text-danger-400',
    ];
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-heart" icon-color="primary">
        <x-slot name="heading">{{ __('admin/dashboard.system_health.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/dashboard.system_health.description') }}</x-slot>

        <div class="space-y-4">
            @if ($healthChecks === null)
                <div class="flex flex-col items-center gap-2 py-4 text-center">
                    <x-filament::icon
                        icon="heroicon-o-clock"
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
                <div class="flex items-center gap-3">
                    <div @class(['flex size-9 shrink-0 items-center justify-center rounded-full', $overallIcons[$healthChecks['overall']][1]])>
                        <x-filament::icon
                            :icon="$overallIcons[$healthChecks['overall']][0]"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </div>

                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">
                            {{ __('admin/dashboard.system_health.overall.'.$healthChecks['overall']) }}
                        </p>

                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            <time
                                datetime="{{ $healthChecks['checkedAt']->toIso8601String() }}"
                                title="{{ $healthChecks['checkedAt']->isoFormat('LLL') }}"
                            >
                                {{ __('admin/dashboard.system_health.last_checked', ['time' => $healthChecks['checkedAt']->diffForHumans()]) }}
                            </time>
                        </p>
                    </div>
                </div>

                <dl class="grid grid-cols-3 gap-2">
                    @foreach ($statusClasses as $status => $statusClass)
                        <div class="rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                            <dt class="truncate text-xs text-gray-500 dark:text-gray-400">
                                {{ __('admin/dashboard.system_health.statuses.'.$status) }}
                            </dt>

                            <dd @class(['text-lg font-semibold tabular-nums', $healthChecks[$status] > 0 ? $statusClass : 'text-gray-400 dark:text-gray-500'])>
                                {{ Number::format($healthChecks[$status]) }}
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            <div class="flex items-center justify-between gap-3 border-t border-gray-200 pt-3 text-sm dark:border-white/10">
                <span class="text-gray-500 dark:text-gray-400">{{ __('admin/dashboard.system_health.scheduled_tasks.label') }}</span>

                @if ($scheduledTaskProblemCount > 0)
                    <span class="text-danger-600 dark:text-danger-400 font-medium">
                        {{ trans_choice('admin/dashboard.system_health.scheduled_tasks.problems', $scheduledTaskProblemCount) }}
                    </span>
                @else
                    <span class="text-success-600 dark:text-success-400 font-medium">
                        {{ __('admin/dashboard.system_health.scheduled_tasks.healthy') }}
                    </span>
                @endif
            </div>

            <div class="flex flex-wrap gap-x-4 gap-y-1">
                <x-filament::link
                    :href="$this->getHealthUrl()"
                    size="sm"
                    icon="heroicon-m-arrow-right"
                    icon-position="after"
                >
                    {{ __('admin/dashboard.system_health.actions.health') }}
                </x-filament::link>

                <x-filament::link
                    :href="$this->getScheduledTasksUrl()"
                    size="sm"
                    icon="heroicon-m-arrow-right"
                    icon-position="after"
                >
                    {{ __('admin/dashboard.system_health.actions.scheduled_tasks') }}
                </x-filament::link>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
