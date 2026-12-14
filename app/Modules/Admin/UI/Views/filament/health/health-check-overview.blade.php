<?php declare(strict_types=1); ?>

{{--
    The indicator cards of a health check's detail page: its uptime over 24 hours and 7 days and, for a check that
    measures something, its main measurement and projection. The cards come ready from
    HealthCheckOverview::getIndicators() and reuse the dashboard's indicator card.
--}}

@use('App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckOverview')

@php
    /** @var HealthCheckOverview $this */
    $indicators = $this->getIndicators();
    $trendViewBox = $this->getTrendViewBox();
    $trendLabel = __('admin/monitoring.health.detail.overview.main_measurement');
@endphp

<x-filament-widgets::widget>
    <div @class([
        'grid gap-4 sm:grid-cols-2',
        'xl:grid-cols-4' => count($indicators) > 2,
    ])>
        @foreach ($indicators as $indicator)
            @include('admin::filament.widgets.partials.indicator-card', compact('indicator', 'trendViewBox', 'trendLabel'))
        @endforeach
    </div>
</x-filament-widgets::widget>
