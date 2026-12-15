<?php declare(strict_types=1); ?>

@use('App\Modules\Announcement\Enums\AnnouncementDisplay')
@use('App\Modules\Announcement\Models\Announcement')
@use('App\Modules\User\Enums\PreferredLocale')
@use('Illuminate\Support\Js')

@php
    $iconTileClasses = match ($typeColor) {
        'danger' => 'bg-danger-50 text-danger-600 dark:bg-danger-950/40 dark:text-danger-400',
        'warning' => 'bg-warning-50 text-warning-600 dark:bg-warning-950/40 dark:text-warning-400',
        default => 'bg-info-50 text-info-600 dark:bg-info-950/40 dark:text-info-400',
    };

    $typeIcon = match ($typeColor) {
        'danger' => 'heroicon-o-shield-exclamation',
        'warning' => 'heroicon-o-exclamation-triangle',
        default => 'heroicon-o-information-circle',
    };

    $imageUrl = $announcement->getFirstMediaUrl(Announcement::IMAGE_MEDIA_COLLECTION);
    $categoryLabel = $announcement->category->label();
    $translatedLocales = $announcement->getTranslatedLocales('title');

    $previewLocales = array_values(array_unique(array_filter(
        [$announcement->source_locale->value, ...array_map(fn (PreferredLocale $preferredLocale): string => $preferredLocale->value, PreferredLocale::cases())],
        fn (string $locale): bool => in_array($locale, $translatedLocales, true),
    )));
@endphp

<div class="space-y-3" x-data="{ previewLocale: @js($previewLocales[0] ?? $announcement->source_locale->value) }">
    @if (count($previewLocales) > 1)
        <x-filament::tabs :label="__('admin/announcements.sections.translations')">
            @foreach ($previewLocales as $previewLocale)
                <x-filament::tabs.item
                    :alpine-active="'previewLocale === '.Js::from($previewLocale)"
                    x-on:click="previewLocale = {{ Js::from($previewLocale) }}"
                >
                    {{ __('admin/announcements.options.locale.' . $previewLocale) }}
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    @endif

    @foreach ($previewLocales as $previewLocale)
        @php
            $title = $announcement->getTranslation('title', $previewLocale);
            $bodyHtml = $announcement->safeBodyHtml($previewLocale);
            $buttonLabel = $announcement->getTranslation('button_label', $previewLocale);
            $hasButton = filled($buttonLabel) && $announcement->button_url !== null;
        @endphp

        <div
            lang="{{ $previewLocale }}"
            x-show="previewLocale === @js($previewLocale)"
            @if (! $loop->first) x-cloak @endif
        >
            @switch ($announcement->display)
                @case (AnnouncementDisplay::Banner)
                    <div class="overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
                        <div
                            role="region"
                            aria-label="{{ $title }}"
                            class="relative flex flex-wrap items-center justify-center gap-x-3 gap-y-1 border-b border-gray-200 bg-gray-50 px-12 py-2.5 text-sm dark:border-white/10 dark:bg-white/5"
                        >
                            <span class="rounded-full bg-gray-950 px-2 py-0.5 text-xs font-semibold text-white dark:bg-white dark:text-gray-950">
                                {{ $categoryLabel }}
                            </span>

                            <span class="font-semibold text-gray-950 dark:text-white">{{ $title }}</span>

                            @if ($hasButton)
                                <a
                                    href="{{ $announcement->button_url }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-semibold text-gray-950 underline underline-offset-4 dark:text-white"
                                >
                                    {{ $buttonLabel }}
                                </a>
                            @endif

                            <div class="absolute inset-e-2 top-1/2 -translate-y-1/2">
                                <x-filament::icon-button
                                    icon="heroicon-m-x-mark"
                                    color="gray"
                                    :label="__('admin/announcements.preview.close_disabled')"
                                    disabled
                                />
                            </div>
                        </div>

                        <div class="prose prose-sm dark:prose-invert max-w-none px-4 py-3 text-gray-600 dark:text-gray-300">
                            {!! $bodyHtml !!}
                        </div>
                    </div>
                    @break
                @case (AnnouncementDisplay::Card)
                    <div class="flex justify-end rounded-xl bg-gray-50 p-6 dark:bg-white/5">
                        <div
                            role="status"
                            class="relative w-full max-w-xs overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg dark:border-white/10 dark:bg-gray-900"
                        >
                            @if ($imageUrl !== '')
                                <img
                                    src="{{ $imageUrl }}"
                                    alt=""
                                    class="aspect-16/7 w-full border-b border-gray-200 object-cover dark:border-white/10"
                                />
                            @endif

                            <div class="absolute inset-e-2 top-2">
                                <x-filament::icon-button
                                    icon="heroicon-m-x-mark"
                                    color="gray"
                                    :label="__('admin/announcements.preview.close_disabled')"
                                    disabled
                                />
                            </div>

                            <div class="space-y-2 p-4">
                                <x-filament::badge :color="$typeColor" size="sm" class="w-fit">
                                    {{ $categoryLabel }}
                                </x-filament::badge>

                                <p class="font-semibold text-gray-950 dark:text-white">{{ $title }}</p>

                                <div class="prose prose-sm dark:prose-invert max-w-none text-gray-600 dark:text-gray-300">
                                    {!! $bodyHtml !!}
                                </div>

                                <div class="flex flex-wrap gap-2 pt-1">
                                    @if ($hasButton)
                                        <x-filament::button
                                            tag="a"
                                            :href="$announcement->button_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            size="sm"
                                        >
                                            {{ $buttonLabel }}
                                        </x-filament::button>
                                    @endif

                                    <x-filament::button size="sm" color="gray" outlined disabled>
                                        {{ __('admin/announcements.preview.acknowledge') }}
                                    </x-filament::button>
                                </div>
                            </div>
                        </div>
                    </div>
                    @break
                @case (AnnouncementDisplay::Feed)
                    <div class="rounded-xl bg-gray-50 p-6 dark:bg-white/5">
                        <section
                            aria-label="{{ __('announcement/system.feed_title') }}"
                            class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900"
                        >
                            <div class="flex items-center gap-2 border-b border-gray-200 py-1.5 ps-4 pe-2 dark:border-white/10">
                                <x-filament::icon icon="heroicon-o-megaphone" class="size-4 text-gray-400" />

                                <span class="flex-1 text-sm font-semibold text-gray-950 dark:text-white">
                                    {{ __('announcement/system.feed_title') }}
                                </span>

                                <x-filament::icon-button
                                    icon="heroicon-m-x-mark"
                                    color="gray"
                                    :label="__('admin/announcements.preview.close_disabled')"
                                    disabled
                                />
                            </div>

                            <div class="flex gap-4 p-4">
                                @if ($imageUrl !== '')
                                    <img
                                        src="{{ $imageUrl }}"
                                        alt=""
                                        class="size-24 shrink-0 rounded-lg object-cover"
                                    />
                                @endif

                                <div class="min-w-0 flex-1 space-y-2">
                                    <x-filament::badge :color="$typeColor" size="sm" class="w-fit">
                                        {{ $categoryLabel }}
                                    </x-filament::badge>

                                    <p class="font-semibold text-gray-950 dark:text-white">{{ $title }}</p>

                                    <div class="prose prose-sm dark:prose-invert max-w-none text-gray-600 dark:text-gray-300">
                                        {!! $bodyHtml !!}
                                    </div>

                                    @if ($hasButton)
                                        <div class="pt-1">
                                            <x-filament::button
                                                tag="a"
                                                :href="$announcement->button_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                size="sm"
                                            >
                                                {{ $buttonLabel }}
                                            </x-filament::button>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </section>
                    </div>
                    @break
                @case (AnnouncementDisplay::Dialog)
                    <div class="flex justify-center rounded-xl bg-gray-950/50 p-6 dark:bg-gray-950/70">
                        <div
                            role="dialog"
                            aria-label="{{ $title }}"
                            class="relative w-full max-w-md overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl dark:border-white/10 dark:bg-gray-900"
                        >
                            @if ($imageUrl !== '')
                                <img
                                    src="{{ $imageUrl }}"
                                    alt=""
                                    class="aspect-16/7 w-full border-b border-gray-200 object-cover dark:border-white/10"
                                />
                            @endif

                            <div class="absolute inset-e-2 top-2">
                                <x-filament::icon-button
                                    icon="heroicon-m-x-mark"
                                    color="gray"
                                    :label="__('admin/announcements.preview.close_disabled')"
                                    disabled
                                />
                            </div>

                            <div class="space-y-3 p-5">
                                <x-filament::badge :color="$typeColor" :icon="$typeIcon" size="sm" class="w-fit">
                                    {{ $announcement->type->label() }}
                                </x-filament::badge>

                                <p class="text-lg font-semibold text-gray-950 dark:text-white">{{ $title }}</p>

                                <div class="prose prose-sm dark:prose-invert max-w-none text-gray-600 dark:text-gray-300">
                                    {!! $bodyHtml !!}
                                </div>
                            </div>

                            <div class="flex flex-wrap justify-end gap-2 border-t border-gray-100 bg-gray-50 px-5 py-3 dark:border-white/5 dark:bg-white/5">
                                @if ($hasButton)
                                    <x-filament::button
                                        tag="a"
                                        :href="$announcement->button_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        size="sm"
                                    >
                                        {{ $buttonLabel }}
                                    </x-filament::button>
                                @endif

                                <x-filament::button size="sm" color="gray" outlined disabled>
                                    {{ __('admin/announcements.preview.acknowledge') }}
                                </x-filament::button>
                            </div>
                        </div>
                    </div>
                    @break
                @default
                    <div class="flex justify-center rounded-xl bg-gray-50 p-6 dark:bg-white/5">
                        <div
                            role="status"
                            class="relative flex w-full max-w-lg gap-3 rounded-xl border border-gray-200 bg-white p-4 pe-12 shadow-lg dark:border-white/10 dark:bg-gray-900"
                        >
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg {{ $iconTileClasses }}">
                                <x-filament::icon :icon="$typeIcon" class="size-4" aria-hidden="true" />
                            </span>

                            <div class="min-w-0 flex-1 space-y-1">
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $title }}</p>

                                <div class="prose prose-sm dark:prose-invert max-w-none text-gray-600 dark:text-gray-300">
                                    {!! $bodyHtml !!}
                                </div>

                                @if ($hasButton)
                                    <div class="pt-2">
                                        <x-filament::button
                                            tag="a"
                                            :href="$announcement->button_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            size="sm"
                                            color="gray"
                                            outlined
                                        >
                                            {{ $buttonLabel }}
                                        </x-filament::button>
                                    </div>
                                @endif
                            </div>

                            <div class="absolute inset-e-2 top-2">
                                <x-filament::icon-button
                                    icon="heroicon-m-x-mark"
                                    color="gray"
                                    :label="__('admin/announcements.preview.close_disabled')"
                                    disabled
                                />
                            </div>
                        </div>
                    </div>

            @endswitch
        </div>
    @endforeach

    <p class="text-sm text-gray-500 dark:text-gray-400">
        {{
            __('admin/announcements.preview.shown_as', [
                'display' => mb_strtolower($announcement->display->label()),
                'audience' => mb_strtolower($announcement->audience->label()),
            ])
        }} &middot; {{ __('admin/announcements.preview.final_look_note') }}
    </p>
</div>
