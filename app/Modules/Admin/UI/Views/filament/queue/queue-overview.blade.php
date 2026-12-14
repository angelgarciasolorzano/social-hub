<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueOverview')

@php
    /** @var QueueOverview $this */
    $indicators = $this->getIndicators();
    $trendViewBox = $this->getTrendViewBox();
    $trendLabel = __('admin/monitoring.queue.overview.heading');
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-queue-list" icon-color="primary">
        <x-slot name="heading">{{ __('admin/monitoring.queue.overview.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/monitoring.queue.overview.description') }}</x-slot>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5">
            @foreach ($indicators as $indicator)
                @include('admin::filament.widgets.partials.indicator-card', compact('indicator', 'trendViewBox', 'trendLabel'))
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
