<?php declare(strict_types=1); ?>

@php
    /**
     * @var string $description
     * @var string $listLabel
     * @var list<array{title: string, url: string, dates: string}> $overlappingAnnouncements
     */
@endphp

<div class="space-y-2">
    <p>{{ $description }}</p>
    <p>{{ $listLabel }}:</p>
    <ul class="list-disc space-y-1 ps-5">
        @foreach ($overlappingAnnouncements as $overlappingAnnouncement)
            <li>
                <a
                    href="{{ $overlappingAnnouncement['url'] }}"
                    class="font-semibold underline underline-offset-2 hover:no-underline"
                >{{ $overlappingAnnouncement['title'] }}</a>
                ({{ $overlappingAnnouncement['dates'] }})
            </li>
        @endforeach
    </ul>
</div>
