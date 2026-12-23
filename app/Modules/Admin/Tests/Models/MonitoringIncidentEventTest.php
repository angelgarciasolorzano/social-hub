<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\Admin\Tests\Support\MonitoringFactories;

it('lists the timeline of an incident oldest first, with who did each thing', function (): void {
    $user = createUserNamed('Ana López');
    $monitoringIncident = MonitoringFactories::incident()->createOne();
    MonitoringFactories::event()->for($monitoringIncident)->createOne();
    MonitoringFactories::event()->for($monitoringIncident)->doneBy($user, MonitoringIncidentEventType::Acknowledged)->createOne();
    MonitoringFactories::event()->for($monitoringIncident)->doneBy($user, MonitoringIncidentEventType::Resolved)->createOne();

    $descriptions = $monitoringIncident->events()->with('user')->get()
        ->map(static fn (MonitoringIncidentEvent $monitoringIncidentEvent): string => $monitoringIncidentEvent->description())
        ->all();

    expect($descriptions)->toBe(['The incident opened', 'Ana López started reviewing it', 'Ana López resolved it']);
});

it('says which severity the incident went up to', function (): void {
    $monitoringIncidentEvent = MonitoringFactories::event()->makeOne([
        'type' => MonitoringIncidentEventType::Escalated,
        'severity' => MonitoringSeverity::Critical,
    ]);

    expect($monitoringIncidentEvent->description())->toBe('The severity went up to Critical');
});

it('keeps an entry without its author once the account is deleted', function (): void {
    $user = createUserNamed('Ana López');
    $monitoringIncidentEvent = MonitoringFactories::event()->doneBy($user, MonitoringIncidentEventType::Resolved)->createOne();

    $user->forceDelete();
    $monitoringIncidentEvent->refresh();

    expect($monitoringIncidentEvent->user_id)->toBeNull()
        ->and($monitoringIncidentEvent->description())->toBe('A deleted account resolved it');
});

it('says which notice was sent', function (MonitoringIncidentNotice $monitoringIncidentNotice, string $description): void {
    $monitoringIncidentEvent = MonitoringFactories::event()->makeOne([
        'type' => MonitoringIncidentEventType::Notified,
        'severity' => MonitoringSeverity::Critical,
        'message' => $monitoringIncidentNotice->value,
    ]);

    expect($monitoringIncidentEvent->description())->toBe($description);
})->with([
    'opening' => [MonitoringIncidentNotice::Opened, 'The opening notice was sent'],
    'worse' => [MonitoringIncidentNotice::Escalated, 'The Critical severity notice was sent'],
    'taken' => [MonitoringIncidentNotice::Acknowledged, 'The notice that someone is reviewing it was sent'],
    'resolution' => [MonitoringIncidentNotice::Resolved, 'The resolution notice was sent'],
]);

it('only says that a notice was sent when the stored notice is unknown', function (?string $storedNotice): void {
    $monitoringIncidentEvent = MonitoringFactories::event()->makeOne([
        'type' => MonitoringIncidentEventType::Notified,
        'message' => $storedNotice,
    ]);

    expect($monitoringIncidentEvent->description())->toBe('A notice was sent');
})->with(['an old notice' => ['digest'], 'no notice' => [null]]);

it('names who wrote a note, or that the account was deleted', function (): void {
    $user = createUserNamed('Ana López');
    $monitoringIncidentEvent = MonitoringFactories::event()->doneBy($user, MonitoringIncidentEventType::NoteAdded)->createOne();

    expect($monitoringIncidentEvent->description())->toBe('Note by Ana López')
        ->and(MonitoringIncidentEventType::NoteAdded->isDoneByAdministrator())->toBeTrue()
        ->and(MonitoringIncidentEventType::Notified->isDoneByAdministrator())->toBeFalse();

    $user->forceDelete();
    $monitoringIncidentEvent->refresh();

    expect($monitoringIncidentEvent->description())->toBe('Note by a deleted account');
});

it('has a description for every type of entry', function (MonitoringIncidentEventType $monitoringIncidentEventType): void {
    $monitoringIncidentEvent = MonitoringFactories::event()->makeOne(['type' => $monitoringIncidentEventType]);

    expect($monitoringIncidentEvent->description())->not->toContain('admin/')->not->toContain(':');
})->with(MonitoringIncidentEventType::cases());

it('deletes the timeline with its incident', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne();
    MonitoringFactories::event()->for($monitoringIncident)->count(2)->create();

    $monitoringIncident->delete();

    expect(MonitoringIncidentEvent::query()->count())->toBe(0);
});
