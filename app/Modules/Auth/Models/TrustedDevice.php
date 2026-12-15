<?php

declare(strict_types=1);

namespace App\Modules\Auth\Models;

use App\Modules\Auth\Database\Factories\TrustedDeviceFactory;
use App\Modules\Auth\Modules\TrustedDevice\Policies\TrustedDevicePolicy;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Override;

/**
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string $name
 * @property string $user_agent
 * @property string $browser
 * @property string $browser_version
 * @property string $os_name
 * @property string $os_version
 * @property bool $is_mobile
 * @property string $ip
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 *
 * @mixin IdeHelperTrustedDevice
 */
#[UseFactory(TrustedDeviceFactory::class)]
#[UsePolicy(TrustedDevicePolicy::class)]
#[Fillable([
    'user_id',
    'token_hash',
    'name',
    'user_agent',
    'browser',
    'browser_version',
    'os_name',
    'os_version',
    'is_mobile',
    'ip',
    'last_used_at',
    'expires_at',
])]
class TrustedDevice extends Model
{
    /**
     * @use HasFactory<TrustedDeviceFactory>
     */
    use HasFactory;

    use SoftDeletes;

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'is_mobile' => 'boolean',
            'last_used_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /**
     * Get the user that owns this trusted device.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Determine whether this device is still within its trust window.
     */
    public function isActive(): bool
    {
        return $this->expires_at->isFuture();
    }

    /**
     * Find the active trusted device for the same fingerprint, or null when
     * `$ip` is null. When `$lockForUpdate` is true, the read is serialised so
     * concurrent `store()` calls cannot both pass the check.
     */
    public static function findActiveMatch(
        User $user,
        string $userAgent,
        string $osName,
        ?string $ip,
        bool $lockForUpdate = false,
    ): ?self {
        if ($ip === null) {
            return null;
        }

        $builder = $user->trustedDevices()
            ->where('user_agent', $userAgent)
            ->where('os_name', $osName)
            ->where('ip', $ip)
            ->whereNull('deleted_at')
            ->where('expires_at', '>', CarbonImmutable::now());

        if ($lockForUpdate) {
            $builder->lockForUpdate();
        }

        return $builder->first();
    }

    /**
     * Find the most recent device for the same fingerprint in any state:
     * active, expired or revoked. Null when `$ip` is null. When
     * `$lockForUpdate` is true the read is serialised with concurrent changes.
     */
    public static function findLatestForFingerprint(
        User $user,
        string $userAgent,
        string $osName,
        ?string $ip,
        bool $lockForUpdate = false,
    ): ?self {
        if ($ip === null) {
            return null;
        }

        $builder = $user->trustedDevices()
            ->withTrashed()
            ->where('user_agent', $userAgent)
            ->where('os_name', $osName)
            ->where('ip', $ip)
            ->latest('id');

        if ($lockForUpdate) {
            $builder->lockForUpdate();
        }

        return $builder->first();
    }

    /**
     * Find any trusted device matching the fingerprint, preferring active over revoked.
     * Used by the UI to surface "already registered" hints regardless of state.
     */
    public static function findAnyMatchForFingerprint(
        User $user,
        string $userAgent,
        string $osName,
        ?string $ip,
    ): ?self {
        $active = self::findActiveMatch($user, $userAgent, $osName, $ip);

        if ($active instanceof self) {
            return $active;
        }

        if ($ip === null) {
            return null;
        }

        return $user->trustedDevices()
            ->onlyTrashed()
            ->where('user_agent', $userAgent)
            ->where('os_name', $osName)
            ->where('ip', $ip)
            ->latest('deleted_at')
            ->first();
    }

    /**
     * Delete prior trusted devices for the same user + UA + OS + IP, excluding
     * `excludeId`. No-ops (with a warning) when `$ip` is null to avoid wiping
     * unrelated devices that share a UA string.
     */
    public static function pruneOlder(
        User $user,
        string $userAgent,
        string $osName,
        ?string $ip,
        int $excludeId,
    ): void {
        if ($ip === null) {
            Log::warning('TrustedDevice::pruneOlder skipped: null IP would risk over-deletion.', [
                'user_id' => $user->getKey(),
                'user_agent' => $userAgent,
                'os_name' => $osName,
                'exclude_id' => $excludeId,
            ]);

            return;
        }

        $user->trustedDevices()
            ->where('user_agent', $userAgent)
            ->where('os_name', $osName)
            ->where('ip', $ip)
            ->whereNull('deleted_at')
            ->where('id', '!=', $excludeId)
            ->delete();
    }

    /**
     * Match the request's trusted_device cookie against an active device for
     * the user. Refreshes `last_used_at` on hit. Returns true to skip 2FA, and
     * never does so unless the user has confirmed two-factor authentication.
     */
    public static function validateAndTouch(User $user, Request $request): bool
    {
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return false;
        }

        $token = $request->cookie('trusted_device');

        if (! is_string($token) || $token === '') {
            return false;
        }

        $builder = $user->trustedDevices()
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('deleted_at')
            ->where('expires_at', '>', CarbonImmutable::now());

        $device = $builder->first();

        if ($device === null) {
            return false;
        }

        $device->forceFill([
            'last_used_at' => CarbonImmutable::now(),
        ])->save();

        return true;
    }
}
