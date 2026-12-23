<?php declare(strict_types=1); ?>

{{--
    The header of an incident's detail: its status with what it means now, its severity, type and problem, only the
    facts that apply to it, the notice of a problem that is still there after someone resolved it, and the link to
    its check or task.
--}}

@php
    use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Schemas\MonitoringIncidentInfolist;

    $header = MonitoringIncidentInfolist::header($getRecord());
@endphp

<x-admin::monitoring.status-header
    :icon="$header['icon']"
    :status="$header['status']"
    :description="$header['description']"
    data-incident-header
>
    <div class="flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
        <x-filament::badge :color="$header['severity']['color']">
            {{ $header['severity']['label'] }}
        </x-filament::badge>

        <span>{{ $header['context'] }}</span>
    </div>

    <dl class="flex flex-wrap gap-x-8 gap-y-2 text-sm">
        @foreach ($header['facts'] as $fact)
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $fact['label'] }}</dt>
                <dd class="font-medium text-gray-950 tabular-nums dark:text-white">{{ $fact['value'] }}</dd>
            </div>
        @endforeach
    </dl>

    @if ($header['stillFailing'] !== null)
        <p
            class="bg-warning-50 text-warning-700 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-300 dark:ring-warning-400/30 flex items-start gap-2 rounded-lg p-3 text-sm ring-1"
            data-incident-still-failing
        >
            <x-filament::icon
                icon="heroicon-o-exclamation-triangle"
                class="mt-0.5 size-4 shrink-0"
                aria-hidden="true"
            />
            <span>{{ $header['stillFailing'] }}</span>
        </p>
    @endif

    <x-slot:action>
        @if ($header['target'] !== null)
            <x-filament::link :href="$header['target']['url']" icon="heroicon-m-arrow-right" icon-position="after">
                {{ $header['target']['label'] }}
            </x-filament::link>
        @endif
    </x-slot:action>
</x-admin::monitoring.status-header>
