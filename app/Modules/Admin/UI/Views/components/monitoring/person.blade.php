<?php declare(strict_types=1); ?>

{{--
    A person who took part in an incident: the round profile picture and the name, which links to the profile when
    whoever looks may view users. The name keeps the color of the text around it, so it can sit inside a colored title,
    and is underlined when it is a link. A deleted account shows a grey circle with a crossed-out user instead of the
    picture, and its name is not a link. The name is built in one piece, escaped, so no space slips in around it. The name can sit inside a sentence, with the text before and after it, such as
    «Note by» and the name. An optional label goes above the name, such as what the person did, and an optional
    description under it, such as when.

    @param  array{name: string, pictureUrl: string|null, url: string|null, isDeleted: bool}  $person
    @param  'sm'|'md'  $size  24 or 32 pixels.
    @param  string  $before
    @param  string  $after
    @param  string|null  $label
    @param  string|null  $description
--}}

@props(['person', 'size' => 'sm', 'before' => '', 'after' => '', 'label' => null, 'description' => null])

@php
    $pictureClasses = $size === 'md' ? 'size-8' : 'size-6';
    $iconClasses = $size === 'md' ? 'size-4' : 'size-3.5';
    $nameHtml = $person['url'] !== null
        ? '<a href="'.e($person['url']).'" class="underline decoration-gray-300 underline-offset-4 hover:decoration-current focus-visible:decoration-current dark:decoration-white/20">'.e($person['name']).'</a>'
        : '<span class="'.($person['isDeleted'] ? 'text-gray-500 dark:text-gray-400' : '').'">'.e($person['name']).'</span>';
@endphp

<span {{ $attributes->class('inline-flex min-w-0 items-center gap-2') }} data-incident-person>
    @if ($person['isDeleted'])
        <span
            class="{{ $pictureClasses }} inline-flex shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400"
            aria-hidden="true"
        >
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
        @if ($label !== null)
            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ $label }}</span>
        @endif

        <span class="break-words">{{ $before }}{!! $nameHtml !!}{{ $after }}</span>

        @if ($description !== null)
            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ $description }}</span>
        @endif
    </span>
</span>
