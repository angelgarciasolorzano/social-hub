<?php declare(strict_types=1); ?>

@use('App\Modules\Admin\Filament\Widgets\NeedsAttentionWidget')

@php
    /** @var NeedsAttentionWidget $this */
    $sections = $this->getSections();
    $announcements = $sections['announcements'];
    $suspensions = $sections['suspensions'];
    $backups = $sections['backups'];
    $incidents = $sections['incidents'];
    $healthChecks = $sections['healthChecks'];
    $scheduledTasks = $sections['scheduledTasks'];
    $queue = $sections['queue'];
@endphp

<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-bell-alert" icon-color="primary">
        <x-slot name="heading">{{ __('admin/dashboard.needs_attention.heading') }}</x-slot>

        <x-slot name="description">{{ __('admin/dashboard.needs_attention.description') }}</x-slot>

        @if ($announcements === null && $suspensions === null && $backups === null && $incidents === null && $healthChecks === null && $scheduledTasks === null && $queue === null)
            <div class="flex flex-col items-center gap-2 py-6 text-center">
                <x-filament::icon icon="heroicon-o-check-circle" class="text-success-500 size-8" aria-hidden="true" />

                <p class="text-sm font-semibold text-gray-950 dark:text-white">
                    {{ __('admin/dashboard.needs_attention.empty_heading') }}
                </p>

                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ __('admin/dashboard.needs_attention.empty_description') }}
                </p>
            </div>
        @else
            <div class="divide-y divide-gray-200 dark:divide-white/10">
                @if ($announcements !== null)
                    <section class="flex gap-3 py-3 first:pt-0 last:pb-0">
                        <div class="bg-warning-50 text-warning-600 dark:bg-warning-400/10 dark:text-warning-400 flex size-9 shrink-0 items-center justify-center rounded-full">
                            <x-filament::icon icon="heroicon-o-megaphone" class="size-5" aria-hidden="true" />
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                                {{ __('admin/dashboard.needs_attention.announcements.heading') }}
                            </h3>

                            <p class="text-sm text-gray-600 dark:text-gray-300">
                                {{ trans_choice('admin/dashboard.needs_attention.announcements.pending', $announcements['pending']) }}
                            </p>

                            @if ($announcements['overdue'] > 0)
                                <p class="text-warning-600 dark:text-warning-400 text-sm">
                                    {{ trans_choice('admin/dashboard.needs_attention.announcements.overdue', $announcements['overdue'], ['days' => $this->getReviewWaitWarningDays()]) }}
                                </p>
                            @endif

                            @if ($announcements['url'] !== null)
                                <x-filament::link
                                    :href="$announcements['url']"
                                    size="sm"
                                    icon="heroicon-m-arrow-right"
                                    icon-position="after"
                                >
                                    {{ __('admin/dashboard.needs_attention.announcements.action') }}
                                </x-filament::link>
                            @endif
                        </div>
                    </section>
                @endif

                @if ($suspensions !== null)
                    <section class="flex gap-3 py-3 first:pt-0 last:pb-0">
                        <div class="bg-danger-50 text-danger-600 dark:bg-danger-400/10 dark:text-danger-400 flex size-9 shrink-0 items-center justify-center rounded-full">
                            <x-filament::icon icon="heroicon-o-user-minus" class="size-5" aria-hidden="true" />
                        </div>

                        <div class="min-w-0 flex-1 space-y-2">
                            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                                {{ __('admin/dashboard.needs_attention.suspended_accounts.heading') }}
                            </h3>

                            <ul class="space-y-1">
                                @foreach ($suspensions as $suspension)
                                    <li class="flex items-baseline justify-between gap-3 text-sm">
                                        @if ($suspension['url'] !== null)
                                            <x-filament::link :href="$suspension['url']" size="sm" class="truncate">
                                                {{ $suspension['name'] }}
                                            </x-filament::link>
                                        @else
                                            <span class="truncate text-gray-950 dark:text-white">{{ $suspension['name'] }}</span>
                                        @endif

                                        @if ($suspension['suspendedAt'] !== null)
                                            <span class="shrink-0 text-gray-500 dark:text-gray-400">
                                                {{ __('admin/dashboard.needs_attention.suspended_accounts.suspended_at', ['time' => $suspension['suspendedAt']->diffForHumans()]) }}
                                            </span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </section>
                @endif

                @if ($backups !== null)
                    <section class="flex gap-3 py-3 first:pt-0 last:pb-0">
                        <div class="bg-danger-50 text-danger-600 dark:bg-danger-400/10 dark:text-danger-400 flex size-9 shrink-0 items-center justify-center rounded-full">
                            <x-filament::icon icon="heroicon-o-circle-stack" class="size-5" aria-hidden="true" />
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                                {{ __('admin/dashboard.needs_attention.backups.heading') }}
                            </h3>

                            <ul class="text-danger-600 dark:text-danger-400 list-inside list-disc text-sm">
                                @if ($backups['unavailable'])
                                    <li>{{ __('admin/dashboard.needs_attention.backups.unavailable') }}</li>
                                @endif

                                @foreach ($backups['problems'] as $problem)
                                    <li>{{ $problem }}</li>
                                @endforeach
                            </ul>

                            <x-filament::link
                                :href="$backups['url']"
                                size="sm"
                                icon="heroicon-m-arrow-right"
                                icon-position="after"
                            >
                                {{ __('admin/dashboard.needs_attention.backups.action') }}
                            </x-filament::link>
                        </div>
                    </section>
                @endif

                @if ($incidents !== null)
                    <section class="flex gap-3 py-3 first:pt-0 last:pb-0">
                        <div class="bg-danger-50 text-danger-600 dark:bg-danger-400/10 dark:text-danger-400 flex size-9 shrink-0 items-center justify-center rounded-full">
                            <x-filament::icon
                                icon="heroicon-o-exclamation-triangle"
                                class="size-5"
                                aria-hidden="true"
                            />
                        </div>

                        <div data-needs-attention-incidents class="min-w-0 flex-1 space-y-2">
                            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                                {{ __('admin/dashboard.needs_attention.incidents.heading') }}
                                <span class="font-normal text-gray-500 dark:text-gray-400">
                                    · {{ trans_choice('admin/dashboard.needs_attention.incidents.unresolved_short', $incidents['unresolved']) }}
                                </span>
                            </h3>

                            <ul class="space-y-1.5">
                                @foreach ($incidents['incidents'] as $incident)
                                    <li data-needs-attention-incident class="flex min-w-0 items-center gap-2 text-sm">
                                        <x-filament::badge
                                            :color="$incident['severityColor']"
                                            size="sm"
                                            class="shrink-0"
                                        >
                                            {{ $incident['severity'] }}
                                        </x-filament::badge>

                                        <a
                                            href="{{ $incident['url'] }}"
                                            title="{{ $incident['target'] }}"
                                            class="text-primary-600 dark:text-primary-400 min-w-0 truncate font-semibold hover:underline focus-visible:underline"
                                        >
                                            {{ $incident['target'] }}
                                        </a>

                                        <span
                                            class="ms-auto shrink-0 text-gray-500 dark:text-gray-400"
                                            title="{{ $incident['openedAt'] }}"
                                        >
                                            {{ $incident['since'] }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>

                            <x-filament::link
                                :href="$incidents['url']"
                                size="sm"
                                icon="heroicon-m-arrow-right"
                                icon-position="after"
                            >
                                @if ($incidents['more'] > 0)
                                    {{ trans_choice('admin/dashboard.needs_attention.incidents.more', $incidents['more']) }}
                                @else
                                    {{ __('admin/dashboard.needs_attention.incidents.action') }}
                                @endif
                            </x-filament::link>
                        </div>
                    </section>
                @endif

                @if ($healthChecks !== null)
                    <section class="flex gap-3 py-3 first:pt-0 last:pb-0">
                        <div @class([
                            'flex size-9 shrink-0 items-center justify-center rounded-full',
                            'bg-danger-50 text-danger-600 dark:bg-danger-400/10 dark:text-danger-400' => $healthChecks['failed'] > 0,
                            'bg-warning-50 text-warning-600 dark:bg-warning-400/10 dark:text-warning-400' => $healthChecks['failed'] === 0,
                        ])>
                            <x-filament::icon icon="heroicon-o-heart" class="size-5" aria-hidden="true" />
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                                {{ __('admin/dashboard.needs_attention.health_checks.heading') }}
                            </h3>

                            @if ($healthChecks['failed'] > 0)
                                <p class="text-danger-600 dark:text-danger-400 text-sm">
                                    {{ trans_choice('admin/dashboard.needs_attention.health_checks.failed', $healthChecks['failed']) }}
                                </p>
                            @endif

                            @if ($healthChecks['warning'] > 0)
                                <p class="text-warning-600 dark:text-warning-400 text-sm">
                                    {{ trans_choice('admin/dashboard.needs_attention.health_checks.warning', $healthChecks['warning']) }}
                                </p>
                            @endif

                            <x-filament::link
                                :href="$healthChecks['url']"
                                size="sm"
                                icon="heroicon-m-arrow-right"
                                icon-position="after"
                            >
                                {{ __('admin/dashboard.needs_attention.health_checks.action') }}
                            </x-filament::link>
                        </div>
                    </section>
                @endif

                @if ($scheduledTasks !== null)
                    <section class="flex gap-3 py-3 first:pt-0 last:pb-0">
                        <div @class([
                            'flex size-9 shrink-0 items-center justify-center rounded-full',
                            'bg-danger-50 text-danger-600 dark:bg-danger-400/10 dark:text-danger-400' => $scheduledTasks['failed'] > 0,
                            'bg-warning-50 text-warning-600 dark:bg-warning-400/10 dark:text-warning-400' => $scheduledTasks['failed'] === 0,
                        ])>
                            <x-filament::icon icon="heroicon-o-clock" class="size-5" aria-hidden="true" />
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                                {{ __('admin/dashboard.needs_attention.scheduled_tasks.heading') }}
                            </h3>

                            @if ($scheduledTasks['late'] > 0)
                                <p class="text-warning-600 dark:text-warning-400 text-sm">
                                    {{ trans_choice('admin/dashboard.needs_attention.scheduled_tasks.late', $scheduledTasks['late']) }}
                                </p>
                            @endif

                            @if ($scheduledTasks['failed'] > 0)
                                <p class="text-danger-600 dark:text-danger-400 text-sm">
                                    {{ trans_choice('admin/dashboard.needs_attention.scheduled_tasks.failed', $scheduledTasks['failed']) }}
                                </p>
                            @endif

                            <x-filament::link
                                :href="$scheduledTasks['url']"
                                size="sm"
                                icon="heroicon-m-arrow-right"
                                icon-position="after"
                            >
                                {{ __('admin/dashboard.needs_attention.scheduled_tasks.action') }}
                            </x-filament::link>
                        </div>
                    </section>
                @endif

                @if ($queue !== null)
                    <section class="flex gap-3 py-3 first:pt-0 last:pb-0">
                        <div @class([
                            'flex size-9 shrink-0 items-center justify-center rounded-full',
                            'bg-danger-50 text-danger-600 dark:bg-danger-400/10 dark:text-danger-400' => $queue['failed'] > 0 || $queue['status'] === 'inactive',
                            'bg-warning-50 text-warning-600 dark:bg-warning-400/10 dark:text-warning-400' => $queue['failed'] === 0 && $queue['status'] !== 'inactive',
                        ])>
                            <x-filament::icon icon="heroicon-o-queue-list" class="size-5" aria-hidden="true" />
                        </div>

                        <div class="min-w-0 flex-1 space-y-1">
                            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">
                                {{ __('admin/dashboard.needs_attention.queue.heading') }}
                            </h3>

                            @if ($queue['failed'] > 0)
                                <p class="text-danger-600 dark:text-danger-400 text-sm">
                                    {{ trans_choice('admin/dashboard.needs_attention.queue.failed', $queue['failed']) }}
                                </p>
                            @endif

                            @if ($queue['status'] === 'inactive')
                                <p class="text-danger-600 dark:text-danger-400 text-sm">
                                    {{ __('admin/dashboard.needs_attention.queue.inactive') }}
                                </p>
                            @elseif ($queue['status'] === 'paused')
                                <p class="text-warning-600 dark:text-warning-400 text-sm">
                                    {{ __('admin/dashboard.needs_attention.queue.paused') }}
                                </p>
                            @endif

                            @if ($queue['longWait'] !== null)
                                <p class="text-warning-600 dark:text-warning-400 text-sm">
                                    {{ __('admin/dashboard.needs_attention.queue.long_wait', $queue['longWait']) }}
                                </p>
                            @endif

                            @if ($queue['unavailable'])
                                <p class="text-warning-600 dark:text-warning-400 text-sm">
                                    {{ __('admin/dashboard.needs_attention.queue.unavailable') }}
                                </p>
                            @endif

                            <x-filament::link
                                :href="$queue['url']"
                                size="sm"
                                icon="heroicon-m-arrow-right"
                                icon-position="after"
                            >
                                {{ __('admin/dashboard.needs_attention.queue.action') }}
                            </x-filament::link>
                        </div>
                    </section>
                @endif
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
