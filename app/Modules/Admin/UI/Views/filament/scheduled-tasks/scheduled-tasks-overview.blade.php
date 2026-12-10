<?php declare(strict_types=1); ?>

@php
    /** @var \App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets\ScheduledTasksOverview $this */
    $indicators = $this->getIndicators();
    $trendViewBox = $this->getTrendViewBox();
    $toneClasses = \App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget::TONE_CLASSES;
    $trendLabel = __('admin/monitoring.scheduled_tasks.overview.trend');
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-clock" icon-color="primary">
        <x-slot name="heading">{{ __('admin/monitoring.scheduled_tasks.overview.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/monitoring.scheduled_tasks.overview.description') }}</x-slot>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
            @foreach ($indicators as $indicator)
                @include('admin::filament.widgets.partials.indicator-card', compact('indicator', 'toneClasses', 'trendViewBox', 'trendLabel'))
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
