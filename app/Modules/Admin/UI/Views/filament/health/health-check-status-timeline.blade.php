<?php declare(strict_types=1); ?>

{{--
    The status changes of a health check over the last 7 days. On top, a bar with the share of the time spent in each
    status and its text, and a filter between all the entries and only the problems, each with its count. Then the
    entries that show, newest first and under their day, in the shared timeline, which escapes every text, and
    'Show more' while some are hidden. Without entries only the empty state shows. Everything comes ready from
    HealthCheckStatusTimeline.
--}}

@use('App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckStatusTimeline')
@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')

@php
    /** @var HealthCheckStatusTimeline $this */
    $dayGroups = $this->dayGroups();
    $filterCounts = $this->filterCounts();
    $statusShares = $filterCounts[HealthCheckStatusTimeline::FILTER_ALL] === 0 ? [] : $this->statusShares();
    $hiddenCount = $this->hiddenCount();
    $nextCount = min($hiddenCount, HealthCheckStatusTimeline::SHOWN_STEP);
    $barClasses = [
        'success' => 'bg-success-500',
        'danger' => 'bg-danger-500',
        'warning' => 'bg-warning-500',
        'info' => 'bg-info-500',
        'gray' => 'bg-gray-400 dark:bg-gray-500',
    ];
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-clock" icon-color="gray">
        <x-slot name="heading">{{ __('admin/health.detail.timeline.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/health.detail.timeline.explanation') }}</x-slot>

        @if ($filterCounts[HealthCheckStatusTimeline::FILTER_ALL] === 0)
            <x-admin::monitoring.timeline :entries="[]" :empty="__('admin/health.detail.timeline.empty')" />
        @else
            <div class="flex flex-col gap-6">
                @if ($statusShares !== [])
                    <div class="flex flex-col gap-2" data-status-shares>
                        <div
                            class="flex h-2.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-white/5"
                            aria-hidden="true"
                        >
                            @foreach ($statusShares as $share)
                                <div
                                    class="{{ $barClasses[$share['tone']] }} h-full"
                                    style="width: {{ $share['percentage'] }}%"
                                ></div>
                            @endforeach
                        </div>

                        <p class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-500 dark:text-gray-400">
                            @foreach ($statusShares as $share)
                                <span class="flex items-center gap-1.5">
                                    <span
                                        class="{{ KeyIndicatorsWidget::TONE_CLASSES[$share['tone'] === 'info' ? 'gray' : $share['tone']]['dot'] }} size-2 shrink-0 rounded-full"
                                        aria-hidden="true"
                                    ></span>
                                    {{ $share['text'] }}
                                </span>
                            @endforeach
                        </p>
                    </div>
                @endif

                <x-filament::tabs :contained="false" class="-mx-1 justify-start">
                    @foreach ([HealthCheckStatusTimeline::FILTER_ALL, HealthCheckStatusTimeline::FILTER_PROBLEMS] as $filter)
                        <x-filament::tabs.item
                            :active="$this->filter === $filter"
                            :badge="$filterCounts[$filter]"
                            wire:click="setFilter('{{ $filter }}')"
                        >
                            {{ __('admin/health.detail.timeline.filters.'.$filter) }}
                        </x-filament::tabs.item>
                    @endforeach
                </x-filament::tabs>

                @if ($dayGroups === [])
                    <x-admin::monitoring.timeline :entries="[]" :empty="__('admin/health.detail.timeline.empty')" />
                @endif

                @foreach ($dayGroups as $dayGroup)
                    <div class="flex flex-col gap-3" data-timeline-day>
                        <h3 class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ $dayGroup['label'] }}</h3>

                        <x-admin::monitoring.timeline :entries="$dayGroup['entries']" />
                    </div>
                @endforeach

                @if ($hiddenCount > 0)
                    <div class="flex justify-center border-t border-gray-200 pt-4 dark:border-white/10">
                        <x-filament::button color="gray" size="sm" icon="heroicon-m-chevron-down" wire:click="showMore">
                            {{ trans_choice('admin/health.detail.timeline.show_more', $nextCount, ['count' => $nextCount]) }}
                        </x-filament::button>
                    </div>
                @endif
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
