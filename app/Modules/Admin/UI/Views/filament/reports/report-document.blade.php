<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Resources\MonitoringReports\Tables\MonitoringReportsTable')

{{--
    One report of the list, drawn as a document: a sheet with the icon of its type, its name and status, and a line
    with its period, size, who asked for it and when it is deleted. While it is generated or after it failed, a line
    says what that means. Every text comes ready from MonitoringReportsTable::document() and is printed escaped.
--}}

@php
    $document = MonitoringReportsTable::document($getRecord());
@endphp

<div data-report-document class="flex min-w-0 items-start gap-3 whitespace-normal">
    <div class="flex h-12 w-10 shrink-0 flex-col items-center justify-center gap-0.5 rounded-md bg-gray-50 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
        <x-filament::icon :icon="$document['icon']" class="size-5 text-primary-500" aria-hidden="true" />
        <span class="text-[0.625rem] leading-none text-gray-500 dark:text-gray-400">PDF</span>
    </div>

    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-medium wrap-break-word text-gray-950 dark:text-white">{{ $document['name'] }}</span>

            <x-filament::badge
                :color="$document['status']['color']"
                :icon="$document['status']['icon']"
                :class="$document['status']['spins'] ? '[&_svg]:animate-spin' : null"
            >
                {{ $document['status']['label'] }}
            </x-filament::badge>
        </div>

        <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">{{ implode(' · ', $document['details']) }}</p>

        @if ($document['notice'] !== null)
            <p
                data-report-notice
                @class([
                    'mt-1 text-sm',
                    'text-danger-600 dark:text-danger-400' => $document['isFailed'],
                    'text-gray-600 dark:text-gray-300' => ! $document['isFailed'],
                ])
            >
                {{ $document['notice'] }}
            </p>
        @endif
    </div>
</div>
