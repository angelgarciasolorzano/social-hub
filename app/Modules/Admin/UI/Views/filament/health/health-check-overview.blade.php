<?php declare(strict_types=1); ?>

{{--
    The uptime of a health check's detail page: the share of OK runs over 24 hours and 7 days, then one mark per day
    of the last 30 days in the shared run strip. Everything comes ready from HealthCheckOverview.
--}}

@use('App\Modules\Admin\Filament\Pages\Health\Widgets\HealthCheckOverview')
@use('App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget')

@php
    /** @var HealthCheckOverview $this */
    $uptimeFigures = $this->uptimeFigures();
    $dayMarks = $this->dayMarks();
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-signal" icon-color="primary">
        <x-slot name="heading">{{ __('admin/health.detail.availability.heading') }}</x-slot>

        <x-slot name="description">
            {{ __('admin/health.detail.availability.description', ['days' => HealthCheckOverview::STRIP_DAYS]) }}
        </x-slot>

        <div class="flex flex-col gap-6">
            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @foreach ($uptimeFigures as $figure)
                    <div>
                        <dt class="text-sm text-gray-600 dark:text-gray-300">{{ $figure['label'] }}</dt>
                        <dd class="mt-1 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <span class="text-2xl font-semibold text-gray-950 dark:text-white">{{ $figure['value'] }}</span>
                            <span class="{{ KeyIndicatorsWidget::TONE_CLASSES[$figure['footer']['tone']]['text'] }} flex items-center gap-1 text-sm font-medium">
                                <x-filament::icon
                                    :icon="$figure['footer']['icon']"
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ $figure['footer']['text'] }}
                            </span>
                        </dd>
                    </div>
                @endforeach
            </dl>

            <x-admin::monitoring.run-strip :runs="$dayMarks" />
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
