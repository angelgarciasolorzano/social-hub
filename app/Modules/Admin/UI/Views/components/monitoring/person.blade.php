<?php declare(strict_types=1); ?>

{{--
    A person who took part in an incident: the round profile picture and the name, which links to the profile when
    whoever looks may view users. The name keeps the color of the text around it, so it can sit inside a colored title,
    and is underlined when it is a link. A deleted account shows a grey circle with a crossed-out user instead of the
    picture, and its name is not a link. An optional description goes under the name, such as when it happened.

    @param  array{name: string, pictureUrl: string|null, url: string|null, isDeleted: bool}  $person
    @param  'sm'|'md'  $size  24 or 32 pixels.
    @param  string|null  $description
--}}

@props(['person', 'size' => 'sm', 'description' => null])

@php
    $pictureClasses = $size === 'md' ? 'size-8' : 'size-6';
    $iconClasses = $size === 'md' ? 'size-4' : 'size-3.5';
@endphp

<span {{ $attributes->class('inline-flex min-w-0 items-center gap-2') }} data-incident-person>
    @if ($person['isDeleted'])
        <span class="{{ $pictureClasses }} inline-flex shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400" aria-hidden="true">
            <x-filament::icon icon="heroicon-o-user-minus" class="{{ $iconClasses }}" />
        </span>
    @else
        <img
            src="{{ $person['pictureUrl'] }}"
            alt="{{ __('admin/incidents.people.picture_alt', ['name' => $person['name']]) }}"
            class="{{ $pictureClasses }} shrink-0 rounded-full object-cover ring-1 ring-gray-950/5 dark:ring-white/10"
            loading="lazy"
        />
    @endif

    <span class="flex min-w-0 flex-col">
        @if ($person['url'] !== null)
            <a
                href="{{ $person['url'] }}"
                class="break-words underline decoration-gray-300 underline-offset-4 hover:decoration-current focus-visible:decoration-current dark:decoration-white/20"
            >{{ $person['name'] }}</a>
        @else
            <span @class(['break-words', 'text-gray-500 dark:text-gray-400' => $person['isDeleted']])>{{ $person['name'] }}</span>
        @endif

        @if ($description !== null)
            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ $description }}</span>
        @endif
    </span>
</span>
