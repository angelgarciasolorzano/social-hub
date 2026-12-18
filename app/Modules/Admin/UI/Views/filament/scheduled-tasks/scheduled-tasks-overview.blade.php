<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksOverview')
@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')

@php
    /** @var ScheduledTasksOverview $this */
    $summary = $this->getSummary();
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-clock" icon-color="primary">
        <x-slot name="heading">{{ __('admin/scheduled-tasks.overview.heading') }}</x-slot>

        <x-slot name="description">{{ $summary['description'] }}</x-slot>

        <x-admin::monitoring.status-summary :statuses="$summary['statuses']" />

        @if ($summary['facts'] !== [])
            <ul class="mt-4 flex flex-col gap-x-6 gap-y-2 text-sm text-gray-600 sm:flex-row sm:flex-wrap dark:text-gray-300">
                @foreach ($summary['facts'] as $fact)
                    <li class="flex min-w-0 items-start gap-2" data-fact="{{ $fact['key'] }}">
                        <x-filament::icon
                            :icon="$fact['icon']"
                            :class="'size-5 shrink-0 '.KeyIndicatorsWidget::TONE_CLASSES[$fact['tone']]['text']"
                            aria-hidden="true"
                        />

                        <span class="min-w-0 wrap-break-word">{{ $fact['text'] }}</span>

                        @if ($fact['trendPoints'] !== null)
                            <svg
                                viewBox="{{ $this->getTrendViewBox() }}"
                                preserveAspectRatio="none"
                                class="text-primary-500 dark:text-primary-400 h-5 w-14 shrink-0"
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
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
