<?php declare(strict_types=1); ?>

{{--
    The indicator cards of a scheduled task's detail page, with the switch between the last 7 and 30 days. The cards
    come ready from ScheduledTaskStatisticsOverview::getIndicators() and reuse the dashboard's indicator card.
--}}

@use('App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskStatisticsOverview')

@php
    /** @var ScheduledTaskStatisticsOverview $this */
    $indicators = $this->getIndicators();
    $period = $this->period();
    $trendViewBox = $this->getTrendViewBox();
    $trendLabel = __('admin/monitoring.scheduled_tasks.detail.charts.runs.heading');
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-presentation-chart-line" icon-color="primary">
        <x-slot name="heading">{{ __('admin/monitoring.scheduled_tasks.detail.statistics.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/monitoring.scheduled_tasks.detail.statistics.description') }}</x-slot>

        <x-slot name="afterHeader">
            <x-filament::tabs>
                @foreach ($this->periodOptions() as $days => $label)
                    <x-filament::tabs.item :active="$period === $days" wire:click="$set('days', {{ $days }})">
                        {{ $label }}
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        </x-slot>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
            @foreach ($indicators as $indicator)
                @include('admin::filament.widgets.partials.indicator-card', compact('indicator', 'trendViewBox', 'trendLabel'))
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
