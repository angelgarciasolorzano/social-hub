<?php declare(strict_types=1); ?>

{{--
    The next times an element runs, soonest first, along a line: horizontal in a wide container and vertical in a
    narrow one. The first one stands out with a text of its own, not only with its color.

    @param  list<array{at: string, ago: string}>  $runs  The date of each run and how long until it, ready to print.
--}}

@props(['runs'])

@if ($runs === [])
    <p {{ $attributes->class('text-sm text-gray-500 dark:text-gray-400') }}>
        {{ __('admin/monitoring.components.next_runs.empty') }}
    </p>
@else
    <div {{ $attributes->class('@container') }}>
        <ol class="flex flex-col @2xl:flex-row">
            @foreach ($runs as $run)
                <li class="relative flex-1 ps-6 pb-4 last:pb-0 @2xl:ps-0 @2xl:pe-4 @2xl:pt-6 @2xl:pb-0">
                    @if (! $loop->last)
                        <span
                            class="absolute start-1.5 top-3 -bottom-2 border-s border-gray-300 @2xl:start-0 @2xl:end-0 @2xl:top-2 @2xl:bottom-auto @2xl:border-s-0 @2xl:border-t dark:border-white/20"
                            aria-hidden="true"
                        ></span>
                    @endif

                    <span
                        @class([
                            'absolute start-0 top-1 size-3 rounded-full ring-4 ring-white @2xl:top-0.5 dark:ring-gray-900',
                            'bg-primary-500' => $loop->first,
                            'border-2 border-gray-400 bg-white dark:border-gray-500 dark:bg-gray-900' => ! $loop->first,
                        ])
                        aria-hidden="true"
                    ></span>

                    @if ($loop->first)
                        <span class="text-primary-600 dark:text-primary-400 block text-xs font-semibold">
                            {{ __('admin/monitoring.components.next_runs.next') }}
                        </span>
                    @endif

                    <span
                        @class([
                            'block text-sm text-gray-950 dark:text-white',
                            'font-semibold' => $loop->first,
                        ])
                    >{{ $run['at'] }}</span>

                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $run['ago'] }}</span>
                </li>
            @endforeach
        </ol>
    </div>
@endif
