<?php declare(strict_types=1); ?>

{{--
    The detail page of one scheduled task. The header comes ready from ViewScheduledTask::header(): the
    task's name, what it does, its status, schedule, cron expression, timezone, grace time and next runs.
--}}

@php
    $header = $this->header();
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
        </div>
    </x-filament::section>
</x-filament-panels::page>
