<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksOverview')

@php
    /** @var ScheduledTasksOverview $this */
    $summary = $this->getSummary();
@endphp

<x-filament-widgets::widget wire:poll.60s>
    <x-filament::section icon="heroicon-o-clock" icon-color="primary">
        <x-slot name="heading">{{ __('admin/scheduled-tasks.overview.heading') }}</x-slot>

        <x-slot name="description">{{ $summary['description'] }}</x-slot>

        <div class="flex flex-col gap-5">
            @if ($summary['problems'] !== [])
                <ul class="flex flex-col gap-2">
                    @foreach ($summary['problems'] as $problem)
                        <li
                            data-problem="{{ $problem['key'] }}"
                            @class([
                                'flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-xl px-4 py-3 ring-1',
                                'bg-danger-50 ring-danger-600/20 dark:bg-danger-400/10 dark:ring-danger-400/30' => $problem['tone'] === 'danger',
                                'bg-warning-50 ring-warning-600/20 dark:bg-warning-400/10 dark:ring-warning-400/30' => $problem['tone'] === 'warning',
                            ])
                        >
                            <div class="flex min-w-0 items-start gap-3">
                                <x-filament::icon
                                    :icon="$problem['icon']"
                                    @class([
                                        'size-5 shrink-0',
                                        'text-danger-600 dark:text-danger-400' => $problem['tone'] === 'danger',
                                        'text-warning-600 dark:text-warning-400' => $problem['tone'] === 'warning',
                                    ])
                                    aria-hidden="true"
                                />

                                <div class="min-w-0 text-sm">
                                    <p class="font-semibold text-gray-950 dark:text-white">{{ $problem['title'] }}</p>

                                    @if ($problem['detail'] !== null)
                                        <p class="wrap-break-word text-gray-600 dark:text-gray-300">
                                            {{ $problem['detail'] }}
                                        </p>
                                    @endif
                                </div>
                            </div>

                            <x-filament::link
                                :href="$problem['link']['url']"
                                :color="$problem['tone']"
                                icon="heroicon-m-arrow-right"
                                icon-position="after"
                                size="sm"
                            >
                                {{ $problem['link']['label'] }}
                            </x-filament::link>
                        </li>
                    @endforeach
                </ul>
            @elseif ($summary['facts'] !== [])
                <p class="flex items-center gap-2 text-sm font-medium text-gray-950 dark:text-white">
                    <x-filament::icon
                        icon="heroicon-o-check-circle"
                        class="text-success-600 dark:text-success-400 size-5 shrink-0"
                        aria-hidden="true"
                    />
                    {{ __('admin/scheduled-tasks.overview.no_problems') }}
                </p>
            @endif

            <x-admin::monitoring.status-summary :statuses="$summary['statuses']" />

            @if ($summary['facts'] !== [])
                <dl class="grid grid-cols-1 gap-3 md:grid-cols-3">
                    @foreach ($summary['facts'] as $fact)
                        <div
                            data-fact="{{ $fact['key'] }}"
                            class="flex min-w-0 flex-col gap-1 rounded-xl bg-gray-50 p-4 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10"
                        >
                            <dt class="text-sm text-gray-500 dark:text-gray-400">{{ $fact['label'] }}</dt>

                            <dd class="flex items-end justify-between gap-3">
                                <span @class([
                                    'min-w-0 text-2xl font-semibold wrap-break-word tabular-nums',
                                    'text-danger-600 dark:text-danger-400' => $fact['tone'] === 'danger',
                                    'text-gray-950 dark:text-white' => $fact['tone'] === 'gray',
                                ])>
                                    {{ $fact['value'] }}
                                </span>

                                @if ($fact['trendPoints'] !== null)
                                    <svg
                                        viewBox="{{ $this->getTrendViewBox() }}"
                                        preserveAspectRatio="none"
                                        @class([
                                            'h-8 w-20 shrink-0',
                                            'text-danger-500 dark:text-danger-400' => $fact['tone'] === 'danger',
                                            'text-gray-400 dark:text-gray-500' => $fact['tone'] === 'gray',
                                        ])
                                        role="img"
                                        aria-label="{{ __('admin/scheduled-tasks.overview.trend') }}"
                                    >
                                        <polyline
                                            points="{{ $fact['trendPoints'] }}"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            vector-effect="non-scaling-stroke"
                                        />
                                    </svg>
                                @endif
                            </dd>

                            @if ($fact['task'] !== null)
                                <dd class="text-sm">
                                    <a
                                        href="{{ $fact['task']['url'] }}"
                                        class="font-medium wrap-break-word text-gray-950 underline-offset-2 hover:underline focus-visible:underline dark:text-white"
                                    >
                                        {{ $fact['task']['label'] }}
                                    </a>
                                </dd>
                            @endif

                            @if ($fact['note'] !== null)
                                <dd class="text-sm text-gray-500 dark:text-gray-400">{{ $fact['note'] }}</dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
