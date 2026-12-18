<?php declare(strict_types=1); ?>

{{--
    The header of a detail page: the state of one element (a task, a check…) with its icon and its text, what the
    element does and, only when there is one, its active problem with what to do about it. It does not repeat the
    name, which is already the title of the page. Every text is printed escaped.

    @param  Heroicon  $icon  The icon of the element.
    @param  array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'info'|'gray'}  $status
    @param  string|null  $description
    @param  array{title: string, since: string|null, detail: string|null, link: array{label: string, url: string}|null}|null  $problem
    @param  ComponentSlot|null  $action  A button that helps with the problem, or that acts on the element without one.
    @param  ComponentSlot  $slot  More facts about the element, under the description.
--}}

@props([
    'icon',
    'status',
    'description' => null,
    'problem' => null,
    'action' => null,
])

@php
    $isWarning = $status['tone'] === 'warning';
    $hasAction = $action !== null && $action->hasActualContent();
@endphp

<x-filament::section :attributes="$attributes">
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start gap-4">
            <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                <x-filament::icon :icon="$icon" class="size-6" aria-hidden="true" />
            </div>

            <div class="flex min-w-0 flex-1 basis-48 flex-col items-start gap-2">
                <x-filament::badge :color="$status['tone']" :icon="$status['icon']" size="lg">
                    {{ $status['label'] }}
                </x-filament::badge>

                @if ($description !== null)
                    <p class="text-sm text-gray-600 dark:text-gray-300">{{ $description }}</p>
                @endif

                @if ($slot->hasActualContent())
                    {{ $slot }}
                @endif
            </div>

            @if ($hasAction && $problem === null)
                <div class="shrink-0">{{ $action }}</div>
            @endif
        </div>

        @if ($problem !== null)
            <div
                role="group"
                aria-label="{{ __('admin/monitoring.components.status_header.problem') }}"
                @class([
                    'flex flex-wrap items-start justify-between gap-x-6 gap-y-3 rounded-xl p-4 ring-1',
                    'bg-warning-50 ring-warning-600/20 dark:bg-warning-400/10 dark:ring-warning-400/30' => $isWarning,
                    'bg-danger-50 ring-danger-600/20 dark:bg-danger-400/10 dark:ring-danger-400/30' => ! $isWarning,
                ])
            >
                <div class="min-w-0 flex-1 basis-64 text-sm">
                    <p class="font-semibold wrap-break-word text-gray-950 dark:text-white">{{ $problem['title'] }}</p>

                    @if ($problem['since'] !== null)
                        <p class="text-gray-600 dark:text-gray-300">
                            {{ __('admin/monitoring.components.status_header.since', ['time' => $problem['since']]) }}
                        </p>
                    @endif

                    @if ($problem['detail'] !== null)
                        <p class="mt-2 wrap-anywhere text-gray-700 dark:text-gray-200">
                            @foreach (explode("\n", trim($problem['detail'])) as $line)
                                <span class="block">{{ $line }}</span>
                            @endforeach
                        </p>
                    @endif
                </div>

                @if ($hasAction || $problem['link'] !== null)
                    <div class="flex flex-wrap items-center gap-4">
                        @if ($problem['link'] !== null)
                            <x-filament::link
                                :href="$problem['link']['url']"
                                icon="heroicon-m-arrow-right"
                                icon-position="after"
                            >
                                {{ $problem['link']['label'] }}
                            </x-filament::link>
                        @endif

                        @if ($hasAction)
                            {{ $action }}
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-filament::section>
