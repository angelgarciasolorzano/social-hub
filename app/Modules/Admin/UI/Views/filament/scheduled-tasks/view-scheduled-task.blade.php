<?php declare(strict_types=1); ?>

{{--
    The detail page of one scheduled task. The status, the last run and the problem of the task go in one header; the data
    comes ready from ViewScheduledTask::header(), problem() and backups(). The incident of the problem is linked next
    to it, so the notices under the header only show the other ones. The last due times come from recentRuns(),
    and how the task is registered, next to its next runs, from technicalDetails(). The severity and silence come from ManagesMonitoringTarget,
    and the cards, charts and history are footer widgets.
--}}

@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')

@php
    $header = $this->header();
    $problem = $this->problem();
    $backups = $this->backups();
    $recentRuns = $this->recentRuns();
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
        :description="$header['lastRun']"
        :problem="$problem"
    >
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

    <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="primary">
        <x-slot name="heading">{{ __('admin/scheduled-tasks.detail.recent_runs.heading') }}</x-slot>

        @if ($recentRuns['runs'] !== [])
            <x-slot name="description">
                {{ trans_choice('admin/scheduled-tasks.detail.recent_runs.description', count($recentRuns['runs'])) }}
            </x-slot>
        @endif

        <div class="flex flex-col gap-4">
            @if ($recentRuns['summary'] !== null)
                <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        <span class="text-2xl font-semibold text-gray-950 dark:text-white">
                            {{ __('admin/scheduled-tasks.detail.recent_runs.finished_count', ['finished' => $recentRuns['summary']['finished'], 'total' => $recentRuns['summary']['total']]) }}
                        </span>
                        {{ trans_choice('admin/scheduled-tasks.detail.recent_runs.finished', $recentRuns['summary']['finished']) }}
                    </p>

                    @if ($recentRuns['summary']['problem'] !== null)
                        <p class="{{ KeyIndicatorsWidget::TONE_CLASSES[$recentRuns['summary']['problem']['tone']]['text'] }} flex items-center gap-1.5 text-sm font-medium">
                            <x-filament::icon
                                :icon="$recentRuns['summary']['problem']['icon']"
                                class="size-5 shrink-0"
                                aria-hidden="true"
                            />
                            {{ $recentRuns['summary']['problem']['text'] }}
                        </p>
                    @endif
                </div>
            @endif

            <x-admin::monitoring.run-strip :runs="$recentRuns['runs']" />
        </div>
    </x-filament::section>

    <div class="grid grid-cols-1 gap-x-6 gap-y-8 lg:grid-cols-2">
        <x-filament::section icon="heroicon-o-calendar-days" icon-color="primary">
            <x-slot name="heading">{{ __('admin/scheduled-tasks.detail.header.next_runs') }}</x-slot>

            <x-slot name="description">
                {{ $header['nextRuns'] === [] ? __('admin/scheduled-tasks.detail.header.no_next_runs') : $header['schedule'] }}
            </x-slot>

            <x-admin::monitoring.next-runs :runs="$header['nextRuns']" />
        </x-filament::section>

        <x-filament::section icon="heroicon-o-command-line" icon-color="primary">
            <x-slot name="heading">{{ __('admin/scheduled-tasks.detail.technical.heading') }}</x-slot>

            <x-slot name="description">{{ __('admin/scheduled-tasks.detail.technical.description') }}</x-slot>

            <dl class="divide-y divide-gray-200 text-sm dark:divide-white/10">
                @foreach ($this->technicalDetails() as $detail)
                    <div class="flex items-start justify-between gap-4 py-3 first:pt-0 last:pb-0">
                        <dt class="shrink-0 text-gray-500 dark:text-gray-400">{{ $detail['label'] }}</dt>
                        <dd class="min-w-0 text-end text-gray-950 dark:text-white">
                            @if ($detail['isCode'])
                                <span class="flex items-center justify-end gap-2">
                                    <span class="font-mono wrap-anywhere">{{ $detail['value'] }}</span>
                                    <x-filament::icon-button
                                        icon="heroicon-o-clipboard-document"
                                        color="gray"
                                        size="sm"
                                        :label="__('filament::components/copyable.label', ['label' => $detail['label']])"
                                        x-data="filamentCopyable"
                                        x-on:click="
                                            copy($el.dataset.value, $el.dataset.copied, 2000, $el.dataset.failed)
                                        "
                                        :data-value="$detail['value']"
                                        :data-copied="__('filament::components/copyable.messages.copied')"
                                        :data-failed="__('filament::components/copyable.messages.failed')"
                                    />
                                </span>
                            @else
                                <span class="wrap-anywhere">{{ $detail['value'] }}</span>
                            @endif

                            @if ($detail['hint'] !== null)
                                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $detail['hint'] }}</span>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <span class="text-sm text-gray-600 dark:text-gray-300" aria-hidden="true">
            {{ __('admin/scheduled-tasks.detail.periods.label') }}:
        </span>

        <x-filament::tabs :label="__('admin/scheduled-tasks.detail.periods.label')" class="mx-0">
            @foreach ($this->periodOptions() as $days => $label)
                <x-filament::tabs.item :active="$this->days === $days" wire:click="$set('days', {{ $days }})">
                    {{ $label }}
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    </div>
</x-filament-panels::page>
