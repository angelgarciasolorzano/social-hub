<?php declare(strict_types=1); ?>

{{--
    The mail of a backup problem (WritesBackupProblemMail). It follows Laravel's notification mail, but the
    salutation, the note under the button and the footer come from admin/backups.notifications, so the whole
    mail is in the application's language. It is left out of Pint (pint.json), because indenting a markdown mail
    turns its lines into code blocks.

    @param  string  $greeting
    @param  list<string>  $introLines
    @param  string  $actionText
    @param  string  $actionUrl
    @param  string  $displayableActionUrl
    @param  list<string>  $outroLines
--}}

<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

# {{ $greeting }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach
<x-mail::button :url="$actionUrl" color="error">
{{ $actionText }}
</x-mail::button>

@foreach ($outroLines as $line)
{{ $line }}

@endforeach
{{ __('admin/backups.notifications.salutation') }}<br>
{{ config('app.name') }}

<x-slot:subcopy>
<x-mail::subcopy>
{{ __('admin/backups.notifications.subcopy', ['action' => $actionText]) }} <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-mail::subcopy>
</x-slot:subcopy>

<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ config('app.name') }}. {{ __('admin/backups.notifications.rights') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
