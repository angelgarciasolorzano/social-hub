<?php declare(strict_types=1); ?>

{{--
    The output the history kept of one run of a scheduled task, shown as escaped text, with a note when it was cut.

    @param  string  $output  The run's output.
    @param  bool  $isTruncated  Whether the history kept only the first characters of it.
    @param  string  $outputLimit  How many characters the history keeps, formatted.
--}}

<div class="flex flex-col gap-3">
    @if ($isTruncated)
        <p class="text-warning-600 dark:text-warning-400 flex items-center gap-1.5 text-sm">
            <x-filament::icon icon="heroicon-o-scissors" class="size-4 shrink-0" aria-hidden="true" />
            {{ __('admin/monitoring.scheduled_tasks.detail.output.truncated', ['count' => $outputLimit]) }}
        </p>
    @endif

    <pre class="max-h-[70vh] overflow-auto rounded-lg bg-gray-950 p-4 font-mono text-xs leading-relaxed whitespace-pre-wrap text-gray-100 ring-1 ring-gray-950/10 dark:bg-black/40 dark:ring-white/10">{{ $output }}</pre>
</div>
