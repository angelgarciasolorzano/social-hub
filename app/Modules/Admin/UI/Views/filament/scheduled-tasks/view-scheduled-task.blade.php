<?php declare(strict_types=1); ?>

{{--
    The detail page of one scheduled task. The header comes ready from ViewScheduledTask::header(): the
    task's name, what it does, its status, schedule, cron expression, timezone, grace time and next runs. The
    related section comes from ViewScheduledTask::related(); the cards, charts and history are footer widgets.
    The severity and silence come from ManagesMonitoringTarget.
--}}

@php
    $header = $this->header();
    $related = $this->related();
    $targetSettings = $this->monitoringTargetSettings();
@endphp

<x-filament-panels::page>
    <x-filament::section>
        <div class="flex flex-col gap-6">
            <div class="flex items-start gap-4">
                <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                    <x-filament::icon :icon="$header['icon']" class="size-6" aria-hidden="true" />
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $header['label'] }}</h2>

                        <x-filament::badge :color="$header['statusColor']"> {{ $header['status'] }} </x-filament::badge>
                    </div>

                    @if ($header['storedName'] !== null)
                        <p class="mt-0.5 font-mono text-xs text-gray-500 dark:text-gray-400">
                            {{ __('admin/monitoring.scheduled_tasks.detail.header.stored_name') }}: {{ $header['storedName'] }}
                        </p>
                    @endif

                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                        <span class="sr-only">{{ __('admin/monitoring.scheduled_tasks.detail.header.what_it_does') }}:</span>
                        {{ $header['description'] }}
                    </p>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-2">
                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/monitoring.scheduled_tasks.detail.header.schedule') }}
                        </dt>
                        <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $header['schedule'] }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/monitoring.scheduled_tasks.detail.header.cron_expression') }}
                        </dt>
                        <dd class="mt-1 font-mono text-sm text-gray-950 dark:text-white">
                            {{ $header['cronExpression'] }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/monitoring.scheduled_tasks.detail.header.timezone') }}
                        </dt>
                        <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $header['timezone'] }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/monitoring.scheduled_tasks.detail.header.grace_time') }}
                        </dt>
                        <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $header['graceTime'] }}</dd>
                    </div>
                </dl>

                <div>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400">
                        {{ __('admin/monitoring.scheduled_tasks.detail.header.next_runs') }}
                    </p>

                    @if ($header['nextRuns'] === [])
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ __('admin/monitoring.scheduled_tasks.detail.header.no_next_runs') }}
                        </p>
                    @else
                        <ol class="mt-1 flex flex-col gap-1">
                            @foreach ($header['nextRuns'] as $nextRun)
                                <li class="flex items-baseline justify-between gap-3 text-sm">
                                    <span class="text-gray-950 dark:text-white">{{ $nextRun['at'] }}</span>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $nextRun['ago'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </div>

            @if ($header['keepsNoOutput'])
                <p class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-command-line" class="size-4 shrink-0" aria-hidden="true" />
                    {{ __('admin/monitoring.scheduled_tasks.detail.output.not_stored') }}
                </p>
            @endif
        </div>
    </x-filament::section>

    @if ($targetSettings !== null)
        @include('admin::filament.monitoring.target-settings', ['settings' => $targetSettings])
    @endif

    @if ($related['backups'] !== null || $related['health'] !== null)
        <x-filament::section icon="heroicon-o-link" icon-color="gray" compact>
            <x-slot name="heading">{{ __('admin/monitoring.scheduled_tasks.detail.related.heading') }}</x-slot>

            <ul class="flex flex-col divide-y divide-gray-200 dark:divide-white/10">
                @if ($related['health'] !== null)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                        <p class="text-warning-600 dark:text-warning-400 flex items-center gap-2 text-sm">
                            <x-filament::icon icon="heroicon-o-heart" class="size-5 shrink-0" aria-hidden="true" />
                            {{ __('admin/monitoring.scheduled_tasks.detail.related.health_flagged') }}
                        </p>

                        <x-filament::link
                            :href="$related['health']['url']"
                            icon="heroicon-m-arrow-right"
                            icon-position="after"
                        >
                            {{ __('admin/monitoring.scheduled_tasks.detail.related.open_health') }}
                        </x-filament::link>
                    </li>
                @endif

                @if ($related['backups'] !== null)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                        <p class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <x-filament::icon
                                icon="heroicon-o-archive-box"
                                class="size-5 shrink-0 text-gray-400"
                                aria-hidden="true"
                            />
                            <span class="font-medium">{{ __('admin/monitoring.scheduled_tasks.detail.related.backups') }}</span>
                            <span class="text-gray-500 dark:text-gray-400">
                                @if ($related['backups']['unavailable'])
                                    {{ __('admin/common.unavailable') }}
                                @elseif ($related['backups']['lastBackup'] === null)
                                    {{ __('admin/monitoring.scheduled_tasks.detail.related.no_backup') }}
                                @else
                                    {{ __('admin/monitoring.scheduled_tasks.detail.related.last_backup', ['date' => $related['backups']['lastBackup']]) }}
                                @endif
                            </span>
                        </p>

                        <x-filament::link
                            :href="$related['backups']['url']"
                            icon="heroicon-m-arrow-right"
                            icon-position="after"
                        >
                            {{ __('admin/monitoring.scheduled_tasks.detail.related.open_backups') }}
                        </x-filament::link>
                    </li>
                @endif
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>
