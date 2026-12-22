<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Pages\Queue\Widgets\QueueOverview')

{{--
    The header of the queue page: Horizon's status with its context, then the job flow in four steps (two by two on a
    phone) with an arrow between them. The failed step turns red and links to the table below when there is a failure.
    Every text is printed escaped.
--}}

@php
    /** @var QueueOverview $this */
    $status = $this->getStatus();
    $context = $this->getContext();
    $flowSteps = $this->getFlowSteps();
@endphp

<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex flex-col gap-5">
            <div class="flex flex-wrap items-start gap-4">
                <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-queue-list" class="size-6" aria-hidden="true" />
                </div>

                <div class="flex min-w-0 flex-1 basis-48 flex-col items-start gap-2">
                    <x-filament::badge :color="$status['tone']" :icon="$status['icon']" size="lg">
                        {{ $status['label'] }}
                    </x-filament::badge>

                    <p class="text-sm text-gray-600 dark:text-gray-300">{{ $context }}</p>
                </div>
            </div>

            @if ($flowSteps !== [])
                <ol
                    class="grid grid-cols-2 gap-3 lg:grid-cols-[1fr_auto_1fr_auto_1fr_auto_1fr] lg:items-stretch lg:gap-2"
                    aria-label="{{ __('admin/queue.overview.heading') }}"
                >
                    @foreach ($flowSteps as $flowStep)
                        @if (! $loop->first)
                            <li class="hidden items-center text-gray-400 lg:flex dark:text-gray-500" aria-hidden="true">
                                <x-filament::icon icon="heroicon-m-chevron-right" class="size-5" />
                            </li>
                        @endif

                        <li
                            @class([
                                'flex flex-col gap-1 rounded-xl p-4 ring-1',
                                'bg-danger-50 ring-danger-200 dark:bg-danger-500/10 dark:ring-danger-500/30' => $flowStep['isProblem'],
                                'bg-gray-50 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10' => ! $flowStep['isProblem'],
                            ])
                            data-flow-step="{{ $flowStep['key'] }}"
                        >
                            <span @class([
                                'flex items-center gap-1.5 text-sm font-medium',
                                'text-danger-700 dark:text-danger-400' => $flowStep['isProblem'],
                                'text-gray-600 dark:text-gray-300' => ! $flowStep['isProblem'],
                            ])>
                                <x-filament::icon :icon="$flowStep['icon']" class="size-4" aria-hidden="true" />
                                {{ $flowStep['label'] }}
                            </span>

                            <span @class([
                                'text-2xl font-semibold tabular-nums',
                                'text-danger-700 dark:text-danger-400' => $flowStep['isProblem'],
                                'text-gray-950 dark:text-white' => ! $flowStep['isProblem'],
                            ])>
                                {{ $flowStep['value'] }}
                            </span>

                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ implode(' · ', $flowStep['captions']) }}</span>

                            @if ($flowStep['url'] !== null)
                                <x-filament::link
                                    :href="$flowStep['url']"
                                    color="danger"
                                    size="sm"
                                    icon="heroicon-m-arrow-down"
                                >
                                    {{ __('admin/queue.flow.failed.link') }}
                                </x-filament::link>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
