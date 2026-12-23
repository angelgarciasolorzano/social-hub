<?php

declare(strict_types=1);

namespace App\Modules\Admin\Models;

use App\Modules\Admin\Database\Factories\MonitoringIncidentEventFactory;
use App\Modules\Admin\Enums\MonitoringIncidentEventType;
use App\Modules\Admin\Enums\MonitoringIncidentNotice;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * An append-only entry of an incident's timeline. `severity` is the one the incident had from then on, and
 * `message` what the check or task reported; for a sent notice, `message` is the notice (`MonitoringIncidentNotice`),
 * and for a note, the administrator's text.
 *
 * @property int $id
 * @property int $monitoring_incident_id
 * @property MonitoringIncidentEventType $type
 * @property int|null $user_id
 * @property MonitoringSeverity|null $severity
 * @property string|null $message
 * @property CarbonImmutable|null $created_at
 * @property-read MonitoringIncident $monitoringIncident
 * @property-read User|null $user
 *
 * @mixin IdeHelperMonitoringIncidentEvent
 */
#[UseFactory(MonitoringIncidentEventFactory::class)]
#[Fillable([
    'monitoring_incident_id',
    'type',
    'user_id',
    'severity',
    'message',
])]
class MonitoringIncidentEvent extends Model
{
    /** @use HasFactory<MonitoringIncidentEventFactory> */
    use HasFactory;

    /**
     * An entry has a creation time but is never updated.
     */
    public const null UPDATED_AT = null;

    /**
     * The longest note an administrator can add to an incident.
     */
    public const int NOTE_MAX_LENGTH = 1000;

    /**
     * What happened in the current language, with who did it or that the account no longer exists. A sent notice
     * says which one, or only that a notice was sent when the stored notice is unknown.
     */
    public function description(): string
    {
        $translationKey = 'admin/incidents.timeline.events.'.$this->type->value;

        if ($this->type === MonitoringIncidentEventType::Notified) {
            $translationKey .= '.'.(MonitoringIncidentNotice::tryFrom($this->message ?? '')->value ?? 'unknown');
        }

        if ($this->type->isDoneByAdministrator() && $this->user === null) {
            return TranslatedText::of($translationKey.'_by_deleted_user');
        }

        return TranslatedText::of($translationKey, [
            'name' => $this->user->name ?? '',
            'severity' => $this->severity?->label() ?? '',
        ]);
    }

    /**
     * Get the incident of this entry.
     *
     * @return BelongsTo<MonitoringIncident, $this>
     */
    public function monitoringIncident(): BelongsTo
    {
        return $this->belongsTo(MonitoringIncident::class);
    }

    /**
     * Get the administrator who did it; null for what the monitoring does or once the account is deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'type' => MonitoringIncidentEventType::class,
            'severity' => MonitoringSeverity::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
