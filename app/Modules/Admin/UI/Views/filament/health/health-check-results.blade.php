<?php declare(strict_types=1); ?>

{{--
    The Health page: a copy of the plugin's own page view (`filament-spatie-health::pages.health-check-results`) with
    its result card (`pages.check-result-card`) written in place, so the name of each check on the latest run links to
    the check's detail page across the whole card, while 'View details' still opens the plugin's quick slide-over with
    its history above the link. A saved run (`?run=`) keeps the cards without links, since the detail page shows the
    check now. Compare it with the plugin's views after updating the plugin.
--}}

@use('App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck')

<x-filament-panels::page>
    <div class="filament-spatie-health">
        @if ($run !== null && $checkResults === null)
            <p class="health-results-empty">
                <x-filament::icon icon="heroicon-o-clock" aria-hidden="true" />
                {{ __('filament-spatie-health::health.run_unavailable') }}
            </p>
        @else
            <div class="health-results-toolbar">
                <div
                    class="health-filter-tabs"
                    role="group"
                    aria-label="{{ __('filament-spatie-health::health.pages.health_check_results.heading') }}"
                >
                    <button
                        type="button"
                        aria-pressed="{{ $needsAttention ? 'false' : 'true' }}"
                        wire:click="$set('needsAttention', false)"
                    >
                        {{ __('filament-spatie-health::health.all_checks') }}
                        <span>{{ $checkResults?->storedCheckResults->count() ?? 0 }}</span>
                    </button>
                    <button
                        type="button"
                        aria-pressed="{{ $needsAttention ? 'true' : 'false' }}"
                        wire:click="$set('needsAttention', true)"
                    >
                        {{ __('filament-spatie-health::health.needs_attention') }}
                        <span>{{ $attentionCount }}</span>
                    </button>
                </div>

                @if ($lastRanAt)
                    <div
                        class="health-run-time"
                        @if ($run === null && $lastRanAt->diffInMinutes() > 5) data-stale @endif
                    >
                        <x-filament::icon icon="heroicon-o-clock" aria-hidden="true" />
                        <span
                            >{{ __($run === null ? 'filament-spatie-health::health.latest_run' : 'filament-spatie-health::health.saved_run') }} ·
                            <time
                                datetime="{{ $lastRanAt->toIso8601String() }}"
                                title="{{ $lastRanAt->isoFormat('LLLL') }}"
                                >{{ $run === null ? $lastRanAt->diffForHumans() : $lastRanAt->isoFormat('LLL') }}</time
                            ></span>
                    </div>
                @endif
            </div>

            @if ($visibleResults?->isNotEmpty())
                <ul class="health-result-grid">
                    @foreach ($visibleResults as $result)
                        @php
                            $label = $result->label ?: $result->name;
                            $message = filled($result->notificationMessage) ? $result->notificationMessage : $result->shortSummary;
                            $preview = \Illuminate\Support\Str::limit($message, 160);
                            $summary = $result->shortSummary;
                            $hasAdditionalSummary = filled($summary) && $summary !== $message && strcasecmp($summary, $result->status) !== 0;
                            $metadata = $healthPlugin->getCheckMetadata($result);
                            $detailUrl = $run === null && ViewHealthCheck::isRegisteredCheck($result->name) ? ViewHealthCheck::getUrl(['check' => $result->name]) : null;
                        @endphp

                        <li
                            @class(['health-result-card', 'relative' => $detailUrl !== null])
                            data-severity="{{ $result->status }}"
                            wire:key="health-check-{{ $result->name }}"
                        >
                            <div class="health-result-heading">
                                <x-filament-spatie-health::check-icon
                                    :name="$result->name"
                                    class="health-result-icon"
                                />
                                <x-filament-spatie-health::status-badge :status="$result->status" />
                            </div>
                            <h2>
                                @if ($detailUrl !== null)
                                    <a
                                        href="{{ $detailUrl }}"
                                        wire:navigate
                                        class="focus-visible:after:ring-primary-500 after:absolute after:inset-0 after:rounded-2xl after:content-[''] hover:underline focus-visible:outline-none focus-visible:after:ring-2"
                                    >{{ $label }}</a>
                                @else
                                    {{ $label }}
                                @endif
                            </h2>
                            @if (filled($preview))
                                <p>{{ $preview }}</p>
                            @endif

                            @if ($hasCheckHistory || $preview !== $message || $hasAdditionalSummary || $metadata !== [])
                                @php($dialogId = $this->getId() . '-check-' . sha1($result->name))
                                <div class="health-result-actions relative z-10">
                                    <x-filament::link
                                        tag="button"
                                        type="button"
                                        size="sm"
                                        aria-haspopup="dialog"
                                        :aria-controls="$dialogId"
                                        :aria-label="__('filament-spatie-health::health.view_details').' · '.$label"
                                        x-on:click="$dispatch('open-modal', { id: $el.getAttribute('aria-controls') })"
                                    >
                                        {{ __('filament-spatie-health::health.view_details') }}
                                    </x-filament::link>
                                </div>

                                @teleport('body')
                                    <x-filament::modal
                                        :id="$dialogId"
                                        :aria-labelledby="$dialogId.'-title'"
                                        slide-over
                                        sticky-header
                                        width="md"
                                    >
                                        <x-slot name="header">
                                            <div class="filament-spatie-health health-details-header">
                                                <x-filament-spatie-health::check-icon
                                                    :name="$result->name"
                                                    class="health-result-icon"
                                                />
                                                <div>
                                                    <h2 id="{{ $dialogId }}-title">{{ $label }}</h2>
                                                    <time
                                                        datetime="{{ $lastRanAt->toIso8601String() }}"
                                                        title="{{ $lastRanAt->isoFormat('LLLL') }}"
                                                    >
                                                        {{ $lastRanAt->isoFormat('lll') }}
                                                    </time>
                                                </div>
                                            </div>
                                        </x-slot>

                                        <div class="filament-spatie-health health-check-details">
                                            <div class="health-details-result" data-severity="{{ $result->status }}">
                                                <x-filament-spatie-health::status-badge :status="$result->status" />
                                                @if ($hasAdditionalSummary)
                                                    <strong>{{ $summary }}</strong>
                                                @endif
                                                @if (filled($message))
                                                    <p>{{ $message }}</p>
                                                @endif
                                            </div>
                                            @if ($metadata !== [])
                                                <section>
                                                    <h3>{{ __('filament-spatie-health::health.recorded_values') }}</h3>
                                                    <dl>
                                                        @foreach ($metadata as $field)
                                                            <div>
                                                                <dt>{{ $field['label'] }}</dt>
                                                                <dd>
                                                                    {{ is_bool($field['value']) ? json_encode($field['value']) : $field['value'] }}
                                                                </dd>
                                                            </div>
                                                        @endforeach
                                                    </dl>
                                                </section>
                                            @endif
                                            @if ($hasCheckHistory)
                                                <div
                                                    x-data="{ history: null }"
                                                    data-dialog="{{ $dialogId }}"
                                                    data-check="{{ $result->name }}"
                                                    x-on:open-modal.window="
                                                        if ($event.detail.id === $el.dataset.dialog)
                                                            history = await $wire.checkHistory($el.dataset.check);
                                                    "
                                                >
                                                    <x-filament::loading-indicator x-show="history === null" />
                                                    <div x-html="history"></div>
                                                </div>
                                            @endif
                                        </div>
                                    </x-filament::modal>
                                @endteleport
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="health-results-empty">
                    <x-filament::icon
                        :icon="$checkResults?->storedCheckResults->isNotEmpty() ? 'heroicon-o-check-circle' : 'heroicon-o-clock'"
                        aria-hidden="true"
                    />
                    {{ __($checkResults?->storedCheckResults->isNotEmpty() ? 'filament-spatie-health::health.none_need_attention' : 'filament-spatie-health::health.no_results') }}
                </p>
            @endif
        @endif
    </div>
</x-filament-panels::page>
