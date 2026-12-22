<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueWorkloadTable')

{{--
    The wait of one queue against its limit: a bar of the share of the limit spent and its text. The bar is green
    within the limit, amber past QueueWorkloadTable::NEAR_WAIT_LIMIT_PERCENT of it and red, with an icon and "over its
    limit", once the wait passes the limit; it is never narrower than QueueWorkloadTable::MIN_WAIT_BAR_PERCENT, so a
    short wait still shows its tone. A queue without a limit shows the text alone. It is the "Wait / limit" cell of
    the queues table and reads its record. Every text is printed escaped.
--}}

@php
    $wait = QueueWorkloadTable::waitAgainstLimit($getRecord());
    $tone = $wait['tone'];
@endphp

<div
    class="flex min-w-40 flex-col gap-1.5 px-3 py-4"
    data-wait-over-limit="{{ $tone === 'over' ? 'true' : 'false' }}"
    data-wait-tone="{{ $tone }}"
>
    <span
        @class([
            'flex items-center gap-1 text-sm tabular-nums',
            'font-medium text-danger-700 dark:text-danger-400' => $tone === 'over',
            'font-medium text-warning-700 dark:text-warning-400' => $tone === 'near',
            'text-gray-950 dark:text-white' => $tone === 'within',
            'text-gray-500 dark:text-gray-400' => $tone === 'none',
        ])
    >
        @if ($tone === 'over')
            <x-filament::icon icon="heroicon-m-exclamation-triangle" class="size-4" aria-hidden="true" />
        @endif

        {{ $wait['text'] }}
    </span>

    @if ($wait['percent'] !== null)
        <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-white/10" aria-hidden="true">
            <div
                @class([
                    'h-full rounded-full',
                    'bg-danger-500' => $tone === 'over',
                    'bg-warning-500' => $tone === 'near',
                    'bg-success-500' => $tone === 'within',
                ])
                style="width: {{ max(QueueWorkloadTable::MIN_WAIT_BAR_PERCENT, $wait['percent']) }}%"
            ></div>
        </div>
    @endif

    @if ($tone === 'over')
        <span class="text-xs font-medium text-danger-700 dark:text-danger-400">
            {{ __('admin/queue.workload.over_limit') }}
        </span>
    @endif
</div>
