<?php declare(strict_types=1); ?>

{{--
    The detail page of one failed job. It opens with the diagnosis from ViewFailedJob::diagnosis() in three columns
    (what failed, where, what to do), then the job's safe data from ViewFailedJob::dataGroups() and the full stack
    trace, folded. Every value is escaped (the place too, folder by folder, so its line breaks after a slash); the
    job's own data is never shown.
--}}

@php
    $diagnosis = $this->diagnosis();
    $dataGroups = $this->dataGroups();
@endphp

<x-filament-panels::page>
    <section
        class="ring-danger-600/20 dark:ring-danger-400/30 grid grid-cols-1 divide-y divide-gray-950/5 rounded-xl bg-white shadow-xs ring-1 md:grid-cols-3 md:divide-x md:divide-y-0 dark:divide-white/10 dark:bg-gray-900"
        data-failed-job-diagnosis
    >
        <div class="flex min-w-0 flex-col gap-2 p-5">
            <h2 class="text-danger-600 dark:text-danger-400 flex items-center gap-2 text-sm font-semibold">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="size-5" aria-hidden="true" />
                {{ __('admin/queue.detail.diagnosis.what') }}
            </h2>

            <p class="font-mono text-xs break-words text-gray-500 dark:text-gray-400">{{ $diagnosis['exceptionClass'] }}</p>

            <p class="text-sm font-medium break-words text-gray-950 dark:text-white">{{ $diagnosis['message'] }}</p>
        </div>

        <div class="flex min-w-0 flex-col gap-2 p-5">
            <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-950 dark:text-white">
                <x-filament::icon icon="heroicon-o-code-bracket" class="size-5 text-gray-400 dark:text-gray-500" aria-hidden="true" />
                {{ __('admin/queue.detail.diagnosis.where') }}
            </h2>

            @if ($diagnosis['place'] !== null)
                {{-- Each folder is escaped on its own; the line may break only after a slash. --}}
                <p class="font-mono text-xs break-words text-gray-950 dark:text-white" data-failed-job-place>{!! collect(explode('/', $diagnosis['place']))->map(static fn (string $folder): string => e($folder))->implode('/<wbr>') !!}</p>

                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin/queue.detail.diagnosis.where_hint') }}</p>
            @else
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('admin/queue.detail.diagnosis.unknown_place') }}</p>
            @endif
        </div>

        <div class="flex min-w-0 flex-col gap-2 p-5">
            <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-950 dark:text-white">
                <x-filament::icon icon="heroicon-o-arrow-path" class="size-5 text-gray-400 dark:text-gray-500" aria-hidden="true" />
                {{ __('admin/queue.detail.diagnosis.next') }}
            </h2>

            @if ($diagnosis['outlook'] !== null)
                <p class="text-sm text-gray-950 dark:text-white">{{ $diagnosis['outlook'] }}</p>
            @endif

            @if ($diagnosis['retry'] !== null)
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $diagnosis['retry'] }}</p>
            @endif
        </div>
    </section>

    <x-filament::section icon="heroicon-o-cube" icon-color="gray">
        <x-slot name="heading">{{ __('admin/queue.detail.data_heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/queue.detail.data_description') }}</x-slot>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            @foreach ($dataGroups as $dataGroup)
                <div class="min-w-0">
                    <h3 class="text-xs font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">
                        {{ $dataGroup['label'] }}
                    </h3>

                    <dl class="mt-3 flex flex-col gap-3">
                        @foreach ($dataGroup['rows'] as $detail)
                            <div class="min-w-0">
                                <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $detail['label'] }}</dt>
                                <dd
                                    @class([
                                        'mt-0.5 text-sm break-words text-gray-950 dark:text-white',
                                        'font-mono text-xs' => $detail['monospace'],
                                    ])
                                >
                                    {{ $detail['value'] }}
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section icon="heroicon-o-document-text" icon-color="gray" collapsible collapsed>
        <x-slot name="heading">{{ __('admin/queue.detail.full_trace') }}</x-slot>

        <pre class="max-h-[60vh] overflow-auto rounded-lg bg-gray-950 p-4 font-mono text-xs leading-relaxed whitespace-pre-wrap text-gray-100 ring-1 ring-gray-950/10 dark:bg-black/40 dark:ring-white/10">{{ $this->trace() }}</pre>
    </x-filament::section>
</x-filament-panels::page>
