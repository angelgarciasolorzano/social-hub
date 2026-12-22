<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueWorkloadList')

{{--
    The queues of the queue page as a list of strips, the most urgent first. Each strip has a dot of the queue's state
    (its tone, read aloud by screen readers) and its name; its wait, with the limit beside it and a bar under them,
    green within the limit, amber near it and red over it, or "No wait" in green; and its three figures, zeros fainter.
    On a phone the strip stacks; from md on, its three parts sit in one row. When Redis does not answer, or there is no
    queue, the list says so. Every text is printed escaped.
--}}

@php
    /** @var QueueWorkloadList $this */
    $isAvailable = $this->isAvailable();
    $queues = $isAvailable ? $this->getQueues() : [];
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-queue-list" icon-color="primary">
        <x-slot name="heading">{{ __('admin/queue.workload.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/queue.workload.queue_description') }}</x-slot>

        @if ($queues === [])
            <div class="flex flex-col items-center gap-2 py-6 text-center" data-queue-list-empty>
                <x-filament::icon
                    :icon="$isAvailable ? 'heroicon-o-queue-list' : 'heroicon-o-signal-slash'"
                    class="size-8 text-gray-400 dark:text-gray-500"
                    aria-hidden="true"
                />

                <p class="text-sm font-semibold text-gray-950 dark:text-white">
                    {{ __($isAvailable ? 'admin/queue.workload.empty_heading' : 'admin/queue.unavailable.heading') }}
                </p>

                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ __($isAvailable ? 'admin/queue.workload.empty_description' : 'admin/queue.unavailable.description') }}
                </p>
            </div>
        @else
            <ul
                class="-my-3 divide-y divide-gray-950/5 dark:divide-white/10"
                aria-label="{{ __('admin/queue.workload.heading') }}"
            >
                @foreach ($queues as $queue)
                    <li
                        class="grid gap-3 py-3 md:grid-cols-[minmax(8rem,1fr)_minmax(12rem,2.2fr)_auto] md:items-center md:gap-6"
                        data-queue-name="{{ $queue['name'] }}"
                        data-queue-tone="{{ $queue['tone'] }}"
                    >
                        <div class="flex min-w-0 items-center gap-2">
                            <span
                                @class([
                                    'size-2 shrink-0 rounded-full',
                                    'bg-danger-500' => $queue['tone'] === 'over',
                                    'bg-warning-500' => $queue['tone'] === 'near',
                                    'bg-success-500' => $queue['tone'] === 'within',
                                    'bg-gray-400 dark:bg-gray-500' => $queue['tone'] === 'none',
                                ])
                                data-queue-dot
                            ></span>
                            <span class="sr-only">{{ $queue['toneLabel'] }}:</span>
                            <span class="truncate text-sm font-semibold text-gray-950 dark:text-white">
                                {{ $queue['name'] }}
                            </span>
                        </div>

                        <div class="flex min-w-0 flex-col gap-1.5">
                            <div class="flex items-baseline justify-between gap-3">
                                <span @class([
                                    'flex items-center gap-1 text-sm tabular-nums',
                                    'font-medium text-danger-600 dark:text-danger-400' => $queue['tone'] === 'over',
                                    'font-medium text-warning-600 dark:text-warning-400' => $queue['tone'] === 'near',
                                    'text-success-600 dark:text-success-400' => $queue['tone'] === 'within' && $queue['hasNoWait'],
                                    'text-gray-950 dark:text-white' => $queue['tone'] === 'within' && ! $queue['hasNoWait'],
                                    'text-gray-500 dark:text-gray-400' => $queue['tone'] === 'none',
                                ])>
                                    @if ($queue['tone'] === 'over')
                                        <x-filament::icon
                                            icon="heroicon-m-exclamation-triangle"
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                    @elseif ($queue['hasNoWait'] && $queue['tone'] === 'within')
                                        <x-filament::icon
                                            icon="heroicon-m-check-circle"
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                    @endif

                                    {{ $queue['waitText'] }}
                                </span>

                                <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ $queue['limitText'] }}</span>
                            </div>

                            <div
                                class="h-1.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-white/10"
                                aria-hidden="true"
                            >
                                @if (($queue['percent'] ?? 0) > 0)
                                    <div
                                        @class([
                                            'h-full rounded-full',
                                            'bg-danger-500' => $queue['tone'] === 'over',
                                            'bg-warning-500' => $queue['tone'] === 'near',
                                            'bg-success-500' => $queue['tone'] === 'within',
                                        ])
                                        style="width: {{ $queue['percent'] }}%"
                                        data-queue-bar
                                    ></div>
                                @endif
                            </div>
                        </div>

                        <dl class="flex gap-6 md:justify-end">
                            @foreach ($queue['figures'] as $figure)
                                <div class="flex min-w-14 flex-col-reverse md:items-end">
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $figure['label'] }}</dt>
                                    <dd @class([
                                        'text-base font-semibold tabular-nums',
                                        'text-gray-400 dark:text-gray-500' => $figure['isZero'],
                                        'text-gray-950 dark:text-white' => ! $figure['isZero'],
                                    ])>
                                        {{ $figure['value'] }}
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
