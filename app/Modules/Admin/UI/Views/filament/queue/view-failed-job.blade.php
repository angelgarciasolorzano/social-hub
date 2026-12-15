<?php declare(strict_types=1); ?>

{{--
    The detail page of one failed job. The rows come ready from ViewFailedJob::details(), with only the payload's
    safe keys, and the error from ViewFailedJob::error(). Every value is escaped; the job's own data is never shown.
--}}

@php
    $details = $this->details();
    $error = $this->error();
@endphp

<x-filament-panels::page>
    <x-filament::section icon="heroicon-o-cube" icon-color="primary">
        <x-slot name="heading">{{ __('admin/monitoring.queue.detail.job_heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/monitoring.queue.detail.payload_notice') }}</x-slot>

        <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($details as $detail)
                <div class="min-w-0">
                    <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $detail['label'] }}</dt>
                    <dd @class([
                        'mt-1 text-sm break-words text-gray-950 dark:text-white',
                        'font-mono text-xs' => $detail['monospace'],
                    ])>
                        {{ $detail['value'] }}
                    </dd>
                </div>
            @endforeach
        </dl>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger">
        <x-slot name="heading">{{ __('admin/monitoring.queue.detail.error_heading') }}</x-slot>

        <div class="flex flex-col gap-4">
            <div>
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">
                    {{ __('admin/monitoring.queue.detail.message') }}
                </p>
                <p class="text-danger-600 dark:text-danger-400 mt-1 font-mono text-sm break-words">
                    {{ $error['message'] }}
                </p>
            </div>

            <details class="group">
                <summary class="cursor-pointer text-sm font-medium text-gray-700 dark:text-gray-200">
                    {{ __('admin/monitoring.queue.detail.trace') }}
                </summary>

                <pre class="mt-3 max-h-[60vh] overflow-auto rounded-lg bg-gray-950 p-4 font-mono text-xs leading-relaxed whitespace-pre-wrap text-gray-100 ring-1 ring-gray-950/10 dark:bg-black/40 dark:ring-white/10">{{ $error['trace'] }}</pre>
            </details>
        </div>
    </x-filament::section>
</x-filament-panels::page>
