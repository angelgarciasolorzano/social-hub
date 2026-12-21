<?php declare(strict_types=1); ?>

{{--
    What happened to an element, one entry after another along a vertical line, in the order given. Each entry has an
    icon, a title and a date, and optionally a badge, some facts (label => value) and a longer text, such as an error.
    Every text is escaped, and a long one breaks instead of widening its container.

    @param  list<array{key?: int|string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'info'|'gray', title: string, date: string, ago?: string, isRunning?: bool, badge?: array{label: string, icon: string}|null, facts?: array<string, int|string>, detail?: array{label: string, text: string}|null}>  $entries
    @param  string|null  $empty  The text without entries, when the general one does not fit.
--}}

@props(['entries', 'empty' => null])

@php
    $toneClasses = [
        'success' => ['icon' => 'bg-success-50 text-success-600 ring-success-600/20 dark:bg-success-400/10 dark:text-success-400 dark:ring-success-400/30', 'title' => 'text-success-600 dark:text-success-400', 'detail' => 'bg-success-50 text-success-700 ring-success-600/10 dark:bg-success-400/10 dark:text-success-300 dark:ring-success-400/20'],
        'danger' => ['icon' => 'bg-danger-50 text-danger-600 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/30', 'title' => 'text-danger-600 dark:text-danger-400', 'detail' => 'bg-danger-50 text-danger-700 ring-danger-600/10 dark:bg-danger-400/10 dark:text-danger-300 dark:ring-danger-400/20'],
        'warning' => ['icon' => 'bg-warning-50 text-warning-600 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-400 dark:ring-warning-400/30', 'title' => 'text-warning-600 dark:text-warning-400', 'detail' => 'bg-warning-50 text-warning-700 ring-warning-600/10 dark:bg-warning-400/10 dark:text-warning-300 dark:ring-warning-400/20'],
        'info' => ['icon' => 'bg-info-50 text-info-600 ring-info-600/20 dark:bg-info-400/10 dark:text-info-400 dark:ring-info-400/30', 'title' => 'text-info-600 dark:text-info-400', 'detail' => 'bg-info-50 text-info-700 ring-info-600/10 dark:bg-info-400/10 dark:text-info-300 dark:ring-info-400/20'],
        'gray' => ['icon' => 'bg-gray-50 text-gray-500 ring-gray-600/20 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10', 'title' => 'text-gray-500 dark:text-gray-400', 'detail' => 'bg-gray-50 text-gray-700 ring-gray-600/10 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10'],
    ];
@endphp

@if ($entries === [])
    <div {{ $attributes->class('flex flex-col items-center gap-3 py-10 text-center') }}>
        <div class="flex size-12 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-white/5 dark:text-gray-500">
            <x-filament::icon icon="heroicon-o-clock" class="size-6" aria-hidden="true" />
        </div>

        <p class="text-sm text-gray-500 dark:text-gray-400">
            {{ $empty ?? __('admin/monitoring.components.timeline.empty') }}
        </p>
    </div>
@else
    <ol {{ $attributes->class('relative') }}>
        @foreach ($entries as $entry)
            <li
                wire:key="timeline-entry-{{ $entry['key'] ?? $loop->index }}"
                class="relative flex gap-4 pb-6 last:pb-0"
            >
                @unless ($loop->last)
                    <span
                        class="absolute inset-s-4 top-9 bottom-0 w-px -translate-x-1/2 bg-gray-200 rtl:translate-x-1/2 dark:bg-white/10"
                        aria-hidden="true"
                    ></span>
                @endunless

                <div @class(['relative flex size-8 shrink-0 items-center justify-center rounded-full ring-1', $toneClasses[$entry['tone']]['icon']])>
                    <x-filament::icon
                        :icon="$entry['icon']"
                        :class="($entry['isRunning'] ?? false) ? 'size-4 animate-spin motion-reduce:animate-none' : 'size-4'"
                        aria-hidden="true"
                    />
                </div>

                <div class="min-w-0 flex-1 pt-1">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <p @class(['text-sm font-semibold', $toneClasses[$entry['tone']]['title']])>
                                {{ $entry['title'] }}
                            </p>

                            @if (($entry['badge'] ?? null) !== null)
                                <x-filament::badge color="gray" size="sm" :icon="$entry['badge']['icon']">
                                    {{ $entry['badge']['label'] }}
                                </x-filament::badge>
                            @endif
                        </div>

                        <span
                            class="text-xs text-gray-500 tabular-nums dark:text-gray-400"
                            title="{{ $entry['ago'] ?? '' }}"
                        >
                            {{ $entry['date'] }}
                        </span>
                    </div>

                    @if (($entry['facts'] ?? []) !== [])
                        <dl class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-300">
                            @foreach ($entry['facts'] as $label => $value)
                                <div class="flex items-center gap-1">
                                    <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                    <dd class="font-medium tabular-nums">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif

                    @if (($entry['detail'] ?? null) !== null)
                        <div @class(['mt-2 rounded-lg p-3 text-xs ring-1', $toneClasses[$entry['tone']]['detail']])>
                            <p class="font-medium">{{ $entry['detail']['label'] }}</p>

                            <p class="mt-1 font-mono wrap-anywhere">
                                <span class="whitespace-pre-line">{{ $entry['detail']['text'] }}</span>
                            </p>
                        </div>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
@endif
