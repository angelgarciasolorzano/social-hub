<?php declare(strict_types=1); ?>

{{--
    The indicator cards of a scheduled task's detail page, over the period the page chose. The cards come
    ready from ScheduledTaskStatisticsOverview::getIndicators() and reuse the dashboard's indicator card.
--}}

@use('App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTaskStatisticsOverview')

@php
    /** @var ScheduledTaskStatisticsOverview $this */
    $indicators = $this->getIndicators();
    $trendViewBox = $this->getTrendViewBox();
    $trendLabel = __('admin/scheduled-tasks.detail.charts.runs.heading');
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-presentation-chart-line" icon-color="primary">
        <x-slot name="heading">{{ __('admin/scheduled-tasks.detail.statistics.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/scheduled-tasks.detail.statistics.description') }}</x-slot>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
            @foreach ($indicators as $indicator)
                @include('admin::filament.widgets.partials.indicator-card', compact('indicator', 'trendViewBox', 'trendLabel'))
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
