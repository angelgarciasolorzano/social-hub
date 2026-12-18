<?php declare(strict_types=1); ?>

{{--
    Today's agenda of the scheduled tasks. A wide container draws one row per task over the 24 hours, with a line at
    the current time; a narrow one lists the same runs by time. Every mark has an icon of its own shape and its text,
    so nothing depends on the color. The data comes ready from ScheduledTasksAgenda::getAgenda().
--}}

@use('App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksAgenda')

@php
    /** @var ScheduledTasksAgenda $this */
    $agenda = $this->getAgenda();
    $now = $agenda['now'];
    $rowClasses = 'grid grid-cols-[15rem_minmax(0,1fr)] items-center gap-4';
    $nowLineClasses = 'border-primary-500 dark:border-primary-400 pointer-events-none absolute inset-y-0 border-s';
@endphp

<x-filament-widgets::widget wire:poll.60s>
    <x-filament::section icon="heroicon-o-calendar-days" icon-color="primary">
        <x-slot name="heading">{{ __('admin/scheduled-tasks.agenda.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/scheduled-tasks.agenda.description') }}</x-slot>

        @if ($agenda['tasks'] === [] && $agenda['frequentTasks'] === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('admin/scheduled-tasks.agenda.empty') }}</p>
        @else
            <div class="@container">
                <ul class="mb-4 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-300">
                    @foreach ($agenda['legend'] as $result)
                        <li class="flex items-center gap-1.5">
                            @include('admin::filament.scheduled-tasks.partials.agenda-mark', ['result' => $result])
                            {{ $result['label'] }}
                        </li>
                    @endforeach
                </ul>

                <div class="hidden @3xl:block">
                    <div @class([$rowClasses, 'text-xs text-gray-500 dark:text-gray-400']) aria-hidden="true">
                        <span></span>

                        <div class="relative h-10">
                            <span
                                @class([
                                    'text-primary-600 dark:text-primary-400 absolute top-0 font-medium whitespace-nowrap',
                                    '-translate-x-full' => $now['position'] > 85,
                                    '-translate-x-1/2' => $now['position'] >= 15 && $now['position'] <= 85,
                                ])
                                style="left: {{ $now['position'] }}%"
                            >
                                {{ $now['label'] }}
                            </span>

                            @foreach ($agenda['axis'] as $moment)
                                <span
                                    class="absolute bottom-1 -translate-x-1/2 tabular-nums"
                                    style="left: {{ $moment['position'] }}%"
                                >
                                    {{ $moment['label'] }}
                                </span>
                            @endforeach
                        </div>
                    </div>

                    @if ($agenda['tasks'] !== [])
                        <ul class="divide-y divide-gray-200 border-y border-gray-200 dark:divide-white/10 dark:border-white/10">
                            @foreach ($agenda['tasks'] as $row)
                                <li class="{{ $rowClasses }}" wire:key="agenda-task-{{ $row['task']['id'] }}">
                                    <div class="min-w-0 py-2">
                                        @include('admin::filament.scheduled-tasks.partials.agenda-task', ['task' => $row['task']])
                                    </div>

                                    <ul class="relative h-full min-h-11">
                                        <li
                                            class="{{ $nowLineClasses }}"
                                            style="left: {{ $now['position'] }}%"
                                            aria-hidden="true"
                                        ></li>

                                        @foreach ($row['marks'] as $mark)
                                            <li
                                                class="absolute top-1/2 flex -translate-x-1/2 -translate-y-1/2 items-center rounded-full bg-white dark:bg-gray-900"
                                                style="left: {{ $mark['position'] }}%"
                                                title="{{ $mark['text'] }}"
                                            >
                                                @include('admin::filament.scheduled-tasks.partials.agenda-mark', ['result' => $mark['result']])
                                                <span class="sr-only">{{ $mark['text'] }}</span>

                                                @if (count($row['marks']) === 1)
                                                    <span
                                                        @class([
                                                            'absolute text-xs whitespace-nowrap text-gray-600 dark:text-gray-300',
                                                            'start-full ms-1.5' => $mark['position'] <= 75,
                                                            'end-full me-1.5' => $mark['position'] > 75,
                                                        ])
                                                        aria-hidden="true"
                                                    >
                                                        <span class="tabular-nums">{{ $mark['time'] }}</span>
                                                        {{ $mark['result']['label'] }}
                                                    </span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                @if ($agenda['tasks'] !== [])
                    <ol class="divide-y divide-gray-200 @3xl:hidden dark:divide-white/10">
                        @php($isNowShown = false)

                        @foreach ($this->getMarksByTime($agenda['tasks']) as $entry)
                            @if (! $isNowShown && $entry['mark']['position'] > $now['position'])
                                @php($isNowShown = true)

                                <li class="text-primary-600 dark:text-primary-400 py-2 text-xs font-medium">
                                    {{ $now['label'] }}
                                </li>
                            @endif

                            <li class="flex items-start gap-3 py-2 text-sm">
                                <span class="w-11 shrink-0 text-gray-500 tabular-nums dark:text-gray-400">{{ $entry['mark']['time'] }}</span>

                                @include('admin::filament.scheduled-tasks.partials.agenda-mark', ['result' => $entry['mark']['result']])

                                <span class="min-w-0">
                                    <a
                                        href="{{ $entry['task']['url'] }}"
                                        class="font-medium wrap-break-word text-gray-950 hover:underline dark:text-white"
                                    >
                                        {{ $entry['task']['label'] }}
                                    </a>

                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $entry['mark']['result']['label'] }}</span>
                                </span>
                            </li>
                        @endforeach

                        @if (! $isNowShown)
                            <li class="text-primary-600 dark:text-primary-400 py-2 text-xs font-medium">
                                {{ $now['label'] }}
                            </li>
                        @endif
                    </ol>
                @endif

                @if ($agenda['frequentTasks'] !== [])
                    <h3 class="mt-6 text-sm font-medium text-gray-950 dark:text-white">
                        {{ __('admin/scheduled-tasks.agenda.frequent_heading') }}
                    </h3>

                    <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('admin/scheduled-tasks.agenda.frequent_description') }}
                    </p>

                    <ul class="divide-y divide-gray-200 border-y border-gray-200 dark:divide-white/10 dark:border-white/10">
                        @foreach ($agenda['frequentTasks'] as $row)
                            <li
                                class="grid items-center gap-4 py-2 @3xl:grid-cols-[15rem_minmax(0,1fr)] @3xl:py-0"
                                wire:key="agenda-frequent-task-{{ $row['task']['id'] }}"
                            >
                                <div class="min-w-0 @3xl:py-2">
                                    @include('admin::filament.scheduled-tasks.partials.agenda-task', ['task' => $row['task']])

                                    <p class="ps-7 text-xs text-gray-500 dark:text-gray-400">{{ $row['summary'] }}</p>
                                </div>

                                <ul class="relative hidden h-full min-h-11 grid-cols-24 items-center @3xl:grid">
                                    <li
                                        class="{{ $nowLineClasses }}"
                                        style="left: {{ $now['position'] }}%"
                                        aria-hidden="true"
                                    ></li>

                                    @foreach ($row['marks'] as $mark)
                                        <li
                                            class="row-start-1 flex justify-center"
                                            style="grid-column-start: {{ $mark['column'] }}"
                                            title="{{ $mark['text'] }}"
                                        >
                                            @include('admin::filament.scheduled-tasks.partials.agenda-mark', ['result' => $mark['result']])
                                            <span class="sr-only">{{ $mark['text'] }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
