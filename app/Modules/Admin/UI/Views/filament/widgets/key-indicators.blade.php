<?php declare(strict_types=1); ?>

@php
    /** @var \App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget $this */
    $indicators = $this->getIndicators();
    $trendViewBox = $this->getTrendViewBox();
    $toneClasses = \App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget::TONE_CLASSES;
    $trendLabel = __('admin/dashboard.key_indicators.trend');
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-chart-bar" icon-color="primary">
        <x-slot name="heading">{{ __('admin/dashboard.key_indicators.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/dashboard.key_indicators.description') }}</x-slot>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($indicators as $indicator)
                @include('admin::filament.widgets.partials.indicator-card', compact('indicator', 'toneClasses', 'trendViewBox', 'trendLabel'))
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
