<?php declare(strict_types=1); ?>

@use('Illuminate\Support\Number')

{{--
    The only queue Horizon works, as a card instead of a table of one row: its name, its pending jobs, the jobs
    running, its processes and its wait against its limit. Every text is printed escaped.

    @param  array{name: string, pending: int, processing: int|null, waitSeconds: int, processes: int, waitLimitSeconds: int|null, exceedsWaitLimit: bool}  $queue
--}}

@php
    $locale = app()->getLocale();
    $figures = [
        ['label' => __('admin/queue.workload.columns.pending'), 'value' => Number::format($queue['pending'], locale: $locale)],
        ['label' => __('admin/queue.workload.processing'), 'value' => $queue['processing'] === null ? '—' : Number::format($queue['processing'], locale: $locale)],
        ['label' => __('admin/queue.workload.columns.processes'), 'value' => Number::format($queue['processes'], locale: $locale)],
    ];
@endphp

<div class="flex flex-col gap-4 p-6" data-single-queue="{{ $queue['name'] }}">
    <x-filament::badge color="gray" class="self-start">{{ $queue['name'] }}</x-filament::badge>

    <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        @foreach ($figures as $figure)
            <div class="flex flex-col gap-1">
                <dt class="text-sm text-gray-500 dark:text-gray-400">{{ $figure['label'] }}</dt>
                <dd class="text-2xl font-semibold text-gray-950 tabular-nums dark:text-white">{{ $figure['value'] }}</dd>
            </div>
        @endforeach

        <div class="col-span-2 flex flex-col gap-1 sm:col-span-1">
            <dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('admin/queue.workload.wait_and_limit') }}</dt>
            <dd>
                @include('admin::filament.queue.queue-wait', ['queue' => $queue, 'inSentence' => true])
            </dd>
        </div>
    </dl>
</div>
