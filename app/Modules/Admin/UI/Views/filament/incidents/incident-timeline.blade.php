<?php declare(strict_types=1); ?>

{{--
    The timeline of an incident: when its problem started and then everything that happened to it, oldest first, as
    `MonitoringIncidentTimeline` gives it. Every text, the stored messages included, is printed escaped.
--}}

@php
    use App\Modules\Admin\Services\MonitoringIncidentTimeline;

    $entries = resolve(MonitoringIncidentTimeline::class)->entries($getRecord());
@endphp

<x-admin::monitoring.timeline :entries="$entries" data-incident-timeline />
