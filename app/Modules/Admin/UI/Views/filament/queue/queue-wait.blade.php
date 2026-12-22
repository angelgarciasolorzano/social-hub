<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueWorkloadTable')

{{--
    The wait of one queue against its limit: a bar of the share of the limit spent and its text, amber with an icon
    and "over its limit" once the wait passes the limit, the text alone when the queue has no limit. It is the
    "Wait / limit" cell of the queues table and the wait of the single queue card. Every text is printed escaped.

    @param  array{name: string, pending: int, processing: int|null, waitSeconds: int, processes: int, waitLimitSeconds: int|null, exceedsWaitLimit: bool}|null  $queue  Given by the card; the cell reads its record.
    @param  bool  $inSentence  Whether the text reads as a sentence ("30 s of 1 min") instead of "30 s / 1 min".
--}}

@php
    $queue ??= $getRecord();
    $inSentence ??= false;
    $isOverLimit = $queue['exceedsWaitLimit'];
    $wait = QueueWorkloadTable::waitAgainstLimit($queue, inSentence: $inSentence);
@endphp

<div
    @class(['flex min-w-40 flex-col gap-1.5', 'px-3 py-4' => ! $inSentence])
    data-wait-over-limit="{{ $isOverLimit ? 'true' : 'false' }}"
>
    <span
        @class([
            'flex items-center gap-1 text-sm tabular-nums',
            'font-medium text-warning-700 dark:text-warning-400' => $isOverLimit,
            'text-gray-950 dark:text-white' => ! $isOverLimit,
        ])
    >
        @if ($isOverLimit)
            <x-filament::icon icon="heroicon-m-exclamation-triangle" class="size-4" aria-hidden="true" />
        @endif

        {{ $wait['text'] }}
    </span>

    @if ($wait['percent'] !== null)
        <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-white/10" aria-hidden="true">
            <div
                @class([
                    'h-full rounded-full',
                    'bg-warning-500' => $isOverLimit,
                    'bg-primary-500' => ! $isOverLimit,
                ])
                style="width: {{ $wait['percent'] }}%"
            ></div>
        </div>
    @endif

    @if ($isOverLimit)
        <span class="text-xs font-medium text-warning-700 dark:text-warning-400">
            {{ __('admin/queue.workload.over_limit') }}
        </span>
    @endif
</div>
