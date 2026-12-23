<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\Admin\Services\MonitoringIncidentManager;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

function incidentAdministrator(AdminRole $adminRole = AdminRole::AdminMonitoringOperator): User
{
    $user = createUser();
    $user->assignRole($adminRole->value);

    return $user;
}

/**
 * Take or resolve the incident as the given administrator.
 */
function handleIncident(string $action, User $user, MonitoringIncident $monitoringIncident): bool
{
    $monitoringIncidentManager = resolve(MonitoringIncidentManager::class);

    return match ($action) {
        'acknowledge' => $monitoringIncidentManager->acknowledge($user, $monitoringIncident),
        'resolve' => $monitoringIncidentManager->resolve($user, $monitoringIncident),
        default => throw new LogicException("Unknown action [{$action}]."),
    };
}

it('takes an open incident with who and when, in its timeline and in the audit', function (): void {
    $user = incidentAdministrator();
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    $hasChanged = handleIncident('acknowledge', $user, $monitoringIncident);

    $monitoringIncident->refresh();
    $monitoringIncidentEvent = MonitoringIncidentEvent::query()->sole();
    $activity = Activity::query()->sole();

    expect($hasChanged)->toBeTrue()
        ->and($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Acknowledged)
        ->and($monitoringIncident->acknowledged_by_user_id)->toBe($user->id)
        ->and($monitoringIncident->acknowledged_at?->toDateTimeString())->toBe('2026-12-16 12:00:00')
        ->and($monitoringIncidentEvent->monitoring_incident_id)->toBe($monitoringIncident->id)
        ->and($monitoringIncidentEvent->type)->toBe(MonitoringIncidentEventType::Acknowledged)
        ->and($monitoringIncidentEvent->user_id)->toBe($user->id)
        ->and($activity->event)->toBe(ActivityLogAdminEvent::MonitoringIncidentAcknowledged->value)
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->properties?->all())->toEqual([
            'incident_id' => $monitoringIncident->id,
            'target_type' => 'health_check',
            'target' => 'Redis',
            'kind' => 'failure',
            'severity' => 'critical',
        ]);
});

it('resolves an incident that still fails without releasing its problem', function (bool $isAcknowledged): void {
    $user = incidentAdministrator();
    $monitoringIncidentFactory = MonitoringFactories::incident();
    $monitoringIncident = ($isAcknowledged ? $monitoringIncidentFactory->acknowledged() : $monitoringIncidentFactory)->createOne();
    $activeKey = $monitoringIncident->active_key;

    $hasChanged = handleIncident('resolve', $user, $monitoringIncident);

    $monitoringIncident->refresh();

    expect($hasChanged)->toBeTrue()
        ->and($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved)
        ->and($monitoringIncident->resolved_by_user_id)->toBe($user->id)
        ->and($monitoringIncident->resolved_at?->toDateTimeString())->toBe('2026-12-16 12:00:00')
        ->and($monitoringIncident->isStillFailing())->toBeTrue()
        ->and($activeKey)->not->toBeNull()
        ->and($monitoringIncident->active_key)->toBe($activeKey)
        ->and(MonitoringIncidentEvent::query()->sole()->type)->toBe(MonitoringIncidentEventType::Resolved)
        ->and(Activity::query()->sole()->event)->toBe(ActivityLogAdminEvent::MonitoringIncidentResolved->value);
})->with(['open' => false, 'under review' => true]);

it('changes nothing when someone else did it first', function (string $action): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne();
    $user = incidentAdministrator();
    handleIncident($action, $user, $monitoringIncident);

    // The second administrator still has the incident as it was before the first one changed it.
    $hasChanged = handleIncident($action, incidentAdministrator(), $monitoringIncident);

    $monitoringIncident->refresh();

    expect($hasChanged)->toBeFalse()
        ->and($monitoringIncident->acknowledged_by_user_id ?? $monitoringIncident->resolved_by_user_id)->toBe($user->id)
        ->and(MonitoringIncidentEvent::query()->count())->toBe(1)
        ->and(Activity::query()->count())->toBe(1);
})->with(['acknowledge', 'resolve']);

it('does not take or resolve an incident that already recovered', function (string $action): void {
    $monitoringIncident = MonitoringFactories::incident()->resolved()->createOne();

    $hasChanged = handleIncident($action, incidentAdministrator(), $monitoringIncident);

    $monitoringIncident->refresh();

    expect($hasChanged)->toBeFalse()
        ->and($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved)
        ->and($monitoringIncident->resolved_by_user_id)->toBeNull()
        ->and(Activity::query()->count())->toBe(0);
})->with(['acknowledge', 'resolve']);

it('refuses a monitoring reader and changes nothing', function (string $action): void {
    $user = incidentAdministrator(AdminRole::AdminMonitoringReader);
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    expect(fn (): bool => handleIncident($action, $user, $monitoringIncident))->toThrow(AuthorizationException::class)
        ->and(MonitoringIncident::query()->sole()->status)->toBe(MonitoringIncidentStatus::Open)
        ->and(MonitoringIncidentEvent::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
})->with(['acknowledge', 'resolve']);

it('adds a note with its author to the timeline and audits it without its text', function (): void {
    $user = incidentAdministrator();
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    $monitoringIncidentEvent = resolve(MonitoringIncidentManager::class)->addNote($user, $monitoringIncident, "  Restarted Redis.\nWatching it.  ");

    $activity = Activity::query()->sole();

    expect(MonitoringIncidentEvent::query()->sole()->is($monitoringIncidentEvent))->toBeTrue()
        ->and($monitoringIncidentEvent->type)->toBe(MonitoringIncidentEventType::NoteAdded)
        ->and($monitoringIncidentEvent->user_id)->toBe($user->id)
        ->and($monitoringIncidentEvent->message)->toBe("Restarted Redis.\nWatching it.")
        ->and($activity->event)->toBe(ActivityLogAdminEvent::MonitoringIncidentNoteAdded->value)
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->properties?->all())->toEqual([
            'incident_id' => $monitoringIncident->id,
            'target_type' => 'health_check',
            'target' => 'Redis',
            'kind' => 'failure',
            'severity' => 'critical',
        ])
        ->and((string) json_encode($activity->properties))->not->toContain('Restarted')
        ->and($monitoringIncident->refresh()->status)->toBe(MonitoringIncidentStatus::Open);
});

it('adds a note to a resolved incident without changing it', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->resolvedByHand()->createOne();
    $resolvedAt = $monitoringIncident->resolved_at?->toDateTimeString();

    resolve(MonitoringIncidentManager::class)->addNote(incidentAdministrator(), $monitoringIncident, 'Root cause: a full disk.');

    $monitoringIncident->refresh();

    expect(MonitoringIncidentEvent::query()->sole()->message)->toBe('Root cause: a full disk.')
        ->and($monitoringIncident->status)->toBe(MonitoringIncidentStatus::Resolved)
        ->and($monitoringIncident->resolved_at?->toDateTimeString())->toBe($resolvedAt);
});

it('keeps a note of exactly the longest length', function (): void {
    $note = str_repeat('á', MonitoringIncidentEvent::NOTE_MAX_LENGTH);

    resolve(MonitoringIncidentManager::class)->addNote(incidentAdministrator(), MonitoringFactories::incident()->createOne(), $note);

    expect(MonitoringIncidentEvent::query()->sole()->message)->toBe($note);
});

it('rejects an empty or too long note and keeps nothing', function (string $text): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    expect(fn (): MonitoringIncidentEvent => resolve(MonitoringIncidentManager::class)->addNote(incidentAdministrator(), $monitoringIncident, $text))
        ->toThrow(InvalidArgumentException::class)
        ->and(MonitoringIncidentEvent::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
})->with([
    'empty' => [''],
    'only spaces' => ["  \n\t "],
    'too long' => [str_repeat('a', MonitoringIncidentEvent::NOTE_MAX_LENGTH + 1)],
]);

it('refuses a note from a monitoring reader and keeps nothing', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->createOne();

    expect(fn (): MonitoringIncidentEvent => resolve(MonitoringIncidentManager::class)->addNote(incidentAdministrator(AdminRole::AdminMonitoringReader), $monitoringIncident, 'A note.'))
        ->toThrow(AuthorizationException::class)
        ->and(MonitoringIncidentEvent::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});

it('resolves several incidents, each with its timeline entry and its audit, and counts them', function (): void {
    $user = incidentAdministrator();
    $monitoringIncidents = [
        MonitoringFactories::incident()->createOne(),
        MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->acknowledged()->createOne(),
        MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->createOne(),
    ];

    $resolvedCount = resolve(MonitoringIncidentManager::class)->resolveMany($user, $monitoringIncidents);

    expect($resolvedCount)->toBe(3)
        ->and(MonitoringIncident::query()->where('status', MonitoringIncidentStatus::Resolved)->where('resolved_by_user_id', $user->id)->count())->toBe(3)
        ->and(MonitoringIncidentEvent::query()->where('type', MonitoringIncidentEventType::Resolved)->count())->toBe(3)
        ->and(Activity::query()->where('event', ActivityLogAdminEvent::MonitoringIncidentResolved->value)->count())->toBe(3);
});

it('skips the incidents that are already resolved and does not count them', function (): void {
    $monitoringIncident = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->resolvedByHand()->createOne();
    $open = MonitoringFactories::incident()->createOne();

    $resolvedCount = resolve(MonitoringIncidentManager::class)->resolveMany(incidentAdministrator(), [$monitoringIncident, $open]);

    expect($resolvedCount)->toBe(1)
        ->and(MonitoringIncidentEvent::query()->count())->toBe(1)
        ->and(Activity::query()->count())->toBe(1)
        ->and($open->refresh()->status)->toBe(MonitoringIncidentStatus::Resolved);
});

it('resolves none of them for a monitoring reader', function (): void {
    $monitoringIncidents = [
        MonitoringFactories::incident()->createOne(),
        MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne(),
    ];

    expect(fn (): int => resolve(MonitoringIncidentManager::class)->resolveMany(incidentAdministrator(AdminRole::AdminMonitoringReader), $monitoringIncidents))
        ->toThrow(AuthorizationException::class)
        ->and(MonitoringIncident::query()->where('status', MonitoringIncidentStatus::Resolved)->count())->toBe(0)
        ->and(MonitoringIncidentEvent::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});
