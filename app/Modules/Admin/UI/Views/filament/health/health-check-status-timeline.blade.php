<?php declare(strict_types=1); ?>

{{--
    The status changes of a health check over the last 7 days, newest first, in the shared timeline, which escapes
    every text. The entries come ready from HealthCheckStatusTimeline::getEntries().
--}}

@use('App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckStatusTimeline')

@php
    /** @var HealthCheckStatusTimeline $this */
    $entries = $this->getEntries();
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-clock" icon-color="gray">
        <x-slot name="heading">{{ __('admin/health.detail.timeline.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/health.detail.timeline.description') }}</x-slot>

        <x-admin::monitoring.timeline :entries="$entries" :empty="__('admin/health.detail.timeline.empty')" />
    </x-filament::section>
</x-filament-widgets::widget>
