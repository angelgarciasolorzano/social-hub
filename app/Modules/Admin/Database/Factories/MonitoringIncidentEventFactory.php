<?php

declare(strict_types=1);

namespace App\Modules\Admin\Database\Factories;

use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Models\MonitoringIncidentEvent;
use App\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<MonitoringIncidentEvent>
 */
class MonitoringIncidentEventFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<MonitoringIncidentEvent>
     */
    #[Override]
    protected $model = MonitoringIncidentEvent::class;

    /**
     * Define the model's default state: the opening of a critical incident.
     *
     * @return array<string, mixed>
     *
     * @phpstan-return array<model-property<MonitoringIncidentEvent>, mixed>
     */
    public function definition(): array
    {
        return [
            'monitoring_incident_id' => MonitoringIncident::factory(),
            'type' => MonitoringIncidentEventType::Opened,
            'user_id' => null,
            'severity' => MonitoringSeverity::Critical,
            'message' => 'Could not connect to Redis.',
        ];
    }

    /**
     * Something the given administrator did.
     */
    public function doneBy(User $user, MonitoringIncidentEventType $monitoringIncidentEventType): static
    {
        return $this->state([
            'type' => $monitoringIncidentEventType,
            'user_id' => $user->id,
            'severity' => null,
            'message' => null,
        ]);
    }

    /**
     * A notice that was sent while the incident was critical.
     */
    public function notified(MonitoringIncidentNotice $monitoringIncidentNotice): static
    {
        return $this->state([
            'type' => MonitoringIncidentEventType::Notified,
            'user_id' => null,
            'severity' => MonitoringSeverity::Critical,
            'message' => $monitoringIncidentNotice->value,
        ]);
    }

    /**
     * A note the given administrator wrote.
     */
    public function note(User $user, string $text): static
    {
        return $this->state([
            'type' => MonitoringIncidentEventType::NoteAdded,
            'user_id' => $user->id,
            'severity' => null,
            'message' => $text,
        ]);
    }
}
