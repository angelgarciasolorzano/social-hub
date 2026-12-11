<?php declare(strict_types=1); ?>

{{--
    The last runs of a scheduled task as a vertical timeline, newest first. Each entry comes ready from
    ScheduledTasksTable::historyEntries(): the result with its icon, the time, the duration, memory,
    exit code and error the log recorded, and a badge on the runs an administrator started from the panel.

    @param  list<array<string, mixed>>  $entries
--}}

@php
    $resultClasses = [
        'finished' => 'bg-success-50 text-success-600 ring-success-600/20 dark:bg-success-400/10 dark:text-success-400 dark:ring-success-400/30',
        'failed' => 'bg-danger-50 text-danger-600 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/30',
        'starting' => 'bg-info-50 text-info-600 ring-info-600/20 dark:bg-info-400/10 dark:text-info-400 dark:ring-info-400/30',
        'skipped' => 'bg-gray-50 text-gray-500 ring-gray-600/20 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10',
    ];
    $labelClasses = [
        'finished' => 'text-success-600 dark:text-success-400',
        'failed' => 'text-danger-600 dark:text-danger-400',
        'starting' => 'text-info-600 dark:text-info-400',
        'skipped' => 'text-gray-500 dark:text-gray-400',
    ];
@endphp

@if ($entries === [])
    <div class="flex flex-col items-center gap-3 py-10 text-center">
        <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-white/5 dark:text-gray-500">
            <x-filament::icon icon="heroicon-o-clock" class="size-6" aria-hidden="true" />
        </div>

        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ __('admin/monitoring.scheduled_tasks.history.empty') }}
        </p>
    </div>
@else
    <ol class="relative">
        @foreach ($entries as $entry)
            <li wire:key="scheduled-task-run-{{ $entry['key'] }}" class="relative flex gap-4 pb-6 last:pb-0">
                @unless ($loop->last)
                    <span
                        class="absolute inset-s-4 top-9 bottom-0 w-px -translate-x-1/2 bg-gray-200 rtl:translate-x-1/2 dark:bg-white/10"
                        aria-hidden="true"
                    ></span>
                @endunless

                <div @class(['relative flex size-8 shrink-0 items-center justify-center rounded-full ring-1', $resultClasses[$entry['result']] ?? $resultClasses['skipped']])>
                    <x-filament::icon
                        :icon="$entry['icon']"
                        :class="$entry['result'] === 'starting' ? 'size-4 animate-spin' : 'size-4'"
                        aria-hidden="true"
                    />
                </div>

                <div class="min-w-0 flex-1 pt-1">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                        <div class="flex items-center gap-2">
                            <p @class(['text-sm font-semibold', $labelClasses[$entry['result']] ?? $labelClasses['skipped']])>
                                {{ $entry['label'] }}
                            </p>

                            @if ($entry['manual'])
                                <x-filament::badge color="gray" size="sm" icon="heroicon-m-hand-raised">
                                    {{ __('admin/monitoring.scheduled_tasks.history.manual') }}
                                </x-filament::badge>
                            @endif
                        </div>

                        <time class="text-xs text-gray-500 tabular-nums dark:text-gray-400" title="{{ $entry['ago'] }}">
                            {{ $entry['at'] }}
                        </time>
                    </div>

                    @if ($entry['duration'] !== null || $entry['memory'] !== null || $entry['exitCode'] !== null)
                        <dl class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-300">
                            @if ($entry['duration'] !== null)
                                <div class="flex items-center gap-1">
                                    <dt class="text-gray-500 dark:text-gray-400">
                                        {{ __('admin/monitoring.scheduled_tasks.history.duration') }}
                                    </dt>
                                    <dd class="font-medium tabular-nums">{{ $entry['duration'] }}</dd>
                                </div>
                            @endif

                            @if ($entry['memory'] !== null)
                                <div class="flex items-center gap-1">
                                    <dt class="text-gray-500 dark:text-gray-400">
                                        {{ __('admin/monitoring.scheduled_tasks.history.memory') }}
                                    </dt>
                                    <dd class="font-medium tabular-nums">{{ $entry['memory'] }}</dd>
                                </div>
                            @endif

                            @if ($entry['exitCode'] !== null)
                                <div class="flex items-center gap-1">
                                    <dt class="text-gray-500 dark:text-gray-400">
                                        {{ __('admin/monitoring.scheduled_tasks.history.exit_code') }}
                                    </dt>
                                    <dd class="font-medium tabular-nums">{{ $entry['exitCode'] }}</dd>
                                </div>
                            @endif
                        </dl>
                    @endif

                    @if ($entry['error'] !== null)
                        <div class="bg-danger-50 ring-danger-600/10 dark:bg-danger-400/10 dark:ring-danger-400/20 mt-2 rounded-lg p-3 ring-1">
                            <p class="text-danger-700 dark:text-danger-300 text-xs font-medium">
                                {{ __('admin/monitoring.scheduled_tasks.history.error') }}
                            </p>

                            <p class="text-danger-700 dark:text-danger-300 mt-1 font-mono text-xs wrap-break-word whitespace-pre-line">
                                {{ $entry['error'] }}
                            </p>
                        </div>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
@endif
