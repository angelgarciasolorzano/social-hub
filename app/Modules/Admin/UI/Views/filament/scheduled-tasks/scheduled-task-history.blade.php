<?php declare(strict_types=1); ?>

{{--
    The last runs of a scheduled task as a timeline, newest first. Each entry comes ready from
    ScheduledTasksTable::historyEntries(): the result with its icon, the time, the duration, memory,
    exit code and error the log recorded, and a badge on the runs an administrator started from the panel.

    @param  list<array<string, mixed>>  $entries
--}}

@php
    $tones = ['finished' => 'success', 'failed' => 'danger', 'starting' => 'info'];

    $timelineEntries = array_map(static fn (array $entry): array => [
        'key' => $entry['key'],
        'icon' => $entry['icon'],
        'tone' => $tones[$entry['result']] ?? 'gray',
        'title' => $entry['label'],
        'date' => $entry['at'],
        'ago' => $entry['ago'],
        'isRunning' => $entry['result'] === 'starting',
        'badge' => $entry['manual'] ? ['label' => __('admin/scheduled-tasks.history.manual'), 'icon' => 'heroicon-m-hand-raised'] : null,
        'facts' => array_filter([
            __('admin/scheduled-tasks.history.duration') => $entry['duration'],
            __('admin/scheduled-tasks.history.memory') => $entry['memory'],
            __('admin/scheduled-tasks.history.exit_code') => $entry['exitCode'],
        ], static fn (int|string|null $fact): bool => $fact !== null),
        'detail' => $entry['error'] === null ? null : ['label' => __('admin/scheduled-tasks.history.error'), 'text' => $entry['error']],
    ], $entries);
@endphp

<x-admin::monitoring.timeline :entries="$timelineEntries" :empty="__('admin/scheduled-tasks.history.empty')" />
