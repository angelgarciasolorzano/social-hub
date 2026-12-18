<?php declare(strict_types=1); ?>

{{--
    The detail page of one scheduled task. The status, what the task does and its problem go in one header; the data
    comes ready from ViewScheduledTask::header(), problem() and backups(). The incident of the problem is linked next
    to it, so the notices under the header only show the other ones. The severity and silence come from
    ManagesMonitoringTarget, and the cards, charts and history are footer widgets.
--}}

@php
    $header = $this->header();
    $problem = $this->problem();
    $backups = $this->backups();
    $targetSettings = $this->monitoringTargetSettings();
    $problemIncident = null;

    if ($problem !== null && $targetSettings !== null) {
        $problemIncident = collect($targetSettings['activeIncidents'])->firstWhere('isFailure', true);
        $targetSettings['activeIncidents'] = array_filter($targetSettings['activeIncidents'], fn (array $incident): bool => $incident !== $problemIncident);
    }
@endphp

<x-filament-panels::page>
    <x-admin::monitoring.status-header
        :icon="$header['icon']"
        :status="$header['status']"
        :description="$header['description']"
        :problem="$problem"
    >
        @if ($header['storedName'] !== null)
            <p class="font-mono text-xs wrap-anywhere text-gray-500 dark:text-gray-400">
                {{ __('admin/scheduled-tasks.detail.header.stored_name') }}: {{ $header['storedName'] }}
            </p>
        @endif

        @if ($backups !== null)
            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-600 dark:text-gray-300">
                <span>
                    @if ($backups['unavailable'])
                        {{ __('admin/scheduled-tasks.detail.related.backups') }}: {{ __('admin/common.unavailable') }}
                    @elseif ($backups['lastBackup'] === null)
                        {{ __('admin/scheduled-tasks.detail.related.no_backup') }}
                    @else
                        {{ __('admin/scheduled-tasks.detail.related.last_backup', ['date' => $backups['lastBackup']]) }}
                    @endif
                </span>

                <x-filament::link :href="$backups['url']" icon="heroicon-m-arrow-right" icon-position="after">
                    {{ __('admin/scheduled-tasks.detail.related.open_backups') }}
                </x-filament::link>
            </p>
        @endif

        <x-slot:action>
            @if ($problemIncident !== null)
                <x-filament::link :href="$problemIncident['url']" icon="heroicon-m-arrow-right" icon-position="after">
                    {{ __('admin/scheduled-tasks.detail.problem.open_incident') }}
                </x-filament::link>
            @endif

            @if ($this->runNowAction->isVisible())
                {{ $this->runNowAction }}
            @endif
        </x-slot:action>
    </x-admin::monitoring.status-header>

    @if ($targetSettings !== null)
        @include('admin::filament.monitoring.target-settings', ['settings' => $targetSettings])
    @endif

    <x-filament::section>
        <div class="flex flex-col gap-6">
            <div class="grid gap-6 lg:grid-cols-3">
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-2">
                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/scheduled-tasks.detail.header.schedule') }}
                        </dt>
                        <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $header['schedule'] }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/scheduled-tasks.detail.header.cron_expression') }}
                        </dt>
                        <dd class="mt-1 font-mono text-sm text-gray-950 dark:text-white">
                            {{ $header['cronExpression'] }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/scheduled-tasks.detail.header.timezone') }}
                        </dt>
                        <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $header['timezone'] }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">
                            {{ __('admin/scheduled-tasks.detail.header.grace_time') }}
                        </dt>
                        <dd class="mt-1 text-sm text-gray-950 dark:text-white">{{ $header['graceTime'] }}</dd>
                    </div>
                </dl>

                <div>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400">
                        {{ __('admin/scheduled-tasks.detail.header.next_runs') }}
                    </p>

                    @if ($header['nextRuns'] === [])
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ __('admin/scheduled-tasks.detail.header.no_next_runs') }}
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
                    {{ __('admin/scheduled-tasks.detail.output.not_stored') }}
                </p>
            @endif
        </div>
    </x-filament::section>
</x-filament-panels::page>
