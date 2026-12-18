<?php declare(strict_types=1); ?>

{{--
    The next times an element runs, soonest first: the first one in a box of its own, led by how long until it, and
    the others in a list under it. The first one stands out with a text of its own, not only with its color.

    @param  list<array{at: string, ago: string}>  $runs  The date of each run and how long until it, ready to print.
--}}

@props(['runs'])

@if ($runs === [])
    <p {{ $attributes->class('text-sm text-gray-500 dark:text-gray-400') }}>
        {{ __('admin/monitoring.components.next_runs.empty') }}
    </p>
@else
    <ol {{ $attributes->class('divide-y divide-gray-200 text-sm dark:divide-white/10') }}>
        @foreach ($runs as $run)
            @if ($loop->first)
                <li class="bg-primary-50 dark:bg-primary-400/10 mb-1 rounded-xl border-none p-4">
                    <span class="text-primary-700 dark:text-primary-400 block text-xs font-semibold">
                        {{ __('admin/monitoring.components.next_runs.next') }}
                    </span>
                    <span class="block text-2xl font-semibold text-gray-950 first-letter:uppercase dark:text-white">
                        {{ $run['ago'] }}
                    </span>
                    <span class="block text-gray-600 first-letter:uppercase dark:text-gray-300">{{ $run['at'] }}</span>
                </li>
            @else
                <li class="flex flex-wrap items-baseline justify-between gap-x-4 py-2.5 last:pb-0">
                    <span class="block text-gray-950 first-letter:uppercase dark:text-white">{{ $run['at'] }}</span>
                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $run['ago'] }}</span>
                </li>
            @endif
        @endforeach
    </ol>
@endif
