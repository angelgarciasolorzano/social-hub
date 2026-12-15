<?php declare(strict_types=1); ?>

{{--
    The mail of a monitoring incident (MonitoringIncidentNotification). It follows Laravel's notification mail, but
    the salutation, the note under the button and the footer come from admin/monitoring.incidents.notifications, so
    the whole mail is in the application's language. It is left out of Pint (pint.json), because indenting a
    markdown mail turns its lines into code blocks.

    @param  string  $greeting
    @param  string  $level
    @param  list<string>  $introLines
    @param  string|null  $actionText
    @param  string|null  $actionUrl
    @param  string  $displayableActionUrl
--}}

<x-mail::layout>
    <x-slot:header>
        <x-mail::header :url="config('app.url')"> {{ config('app.name') }} </x-mail::header>
    </x-slot:header>

    # {{ $greeting }}

    @foreach ($introLines as $line)
        {{ $line }}

    @endforeach
    @isset($actionText)
        <x-mail::button :url="$actionUrl" :color="$level === 'info' ? 'primary' : $level">
            {{ $actionText }}
        </x-mail::button>
    @endisset

    {{ __('admin/monitoring.incidents.notifications.salutation') }}<br />
    {{ config('app.name') }}

    @isset($actionText)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ __('admin/monitoring.incidents.notifications.subcopy', ['action' => $actionText]) }}
                <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    <x-slot:footer>
        <x-mail::footer>
            © {{ date('Y') }} {{ config('app.name') }}. {{ __('admin/monitoring.incidents.notifications.rights') }}
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
