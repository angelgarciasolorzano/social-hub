<?php

declare(strict_types=1);

use App\Modules\Auth\Models\TrustedDevice;
use App\Modules\Auth\Models\TrustedDeviceEvent;
use App\Modules\Auth\Modules\TrustedDevice\Enums\TrustedDeviceAction;
use Illuminate\Support\Facades\Cache;

it('returns 401 to guests without revoking trusted devices', function (): void {
    $trustedDevice = createTrustedDevice();

    $this->withHeader('Accept', 'application/json')
        ->delete(route('user.trusted-devices.destroy-all'), [
            'password' => 'password',
            'terms' => true,
        ])
        ->assertUnauthorized();

    $this->assertNotSoftDeleted($trustedDevice);

    expect(TrustedDeviceEvent::query()->exists())->toBeFalse();
});

it('revokes every active device and records a RevokedAll event for each', function (): void {
    $user = createUser();
    createTrustedDevice($user);
    createTrustedDevice($user);
    createTrustedDevice($user);

    $testResponse = $this->actingAs($user)
        ->delete(route('user.trusted-devices.destroy-all'), [
            'password' => 'password',
            'terms' => true,
        ]);

    $testResponse->assertRedirect()
        ->assertInertiaFlash('type', 'success');

    expect(TrustedDevice::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(TrustedDevice::withTrashed()->where('user_id', $user->id)->count())->toBe(3)
        ->and(TrustedDeviceEvent::query()
            ->where('user_id', $user->id)
            ->where('action', TrustedDeviceAction::RevokedAll)
            ->count())->toBe(3);
});

it('does not re-revoke an already revoked device', function (): void {
    $user = createUser();
    createTrustedDevice($user)->delete();

    $trustedDevice = createTrustedDevice($user);

    $this->actingAs($user)
        ->delete(route('user.trusted-devices.destroy-all'), [
            'password' => 'password',
            'terms' => true,
        ]);

    expect(TrustedDeviceEvent::query()
        ->where('user_id', $user->id)
        ->where('action', TrustedDeviceAction::RevokedAll)
        ->count())->toBe(1)
        ->and($trustedDevice->fresh()?->deleted_at)->not->toBeNull();
});

it('rejects an incorrect password', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);

    $testResponse = $this->actingAs($user)
        ->delete(route('user.trusted-devices.destroy-all'), [
            'password' => 'wrong-password',
            'terms' => true,
        ]);

    $testResponse->assertSessionHasErrors('password');

    expect($trustedDevice->fresh()?->deleted_at)->toBeNull();
});

it('requires the terms to be accepted', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);

    $testResponse = $this->actingAs($user)
        ->delete(route('user.trusted-devices.destroy-all'), [
            'password' => 'password',
            'terms' => false,
        ]);

    $testResponse->assertSessionHasErrors('terms');

    expect($trustedDevice->fresh()?->deleted_at)->toBeNull();
});

it('succeeds without events or cache invalidation when the user has no devices', function (): void {
    $user = createUser();
    warmTrustedDeviceStatsCache($user);

    $testResponse = $this->actingAs($user)
        ->delete(route('user.trusted-devices.destroy-all'), [
            'password' => 'password',
            'terms' => true,
        ]);

    $testResponse->assertRedirect()
        ->assertInertiaFlash('type', 'success');

    expect(TrustedDeviceEvent::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(Cache::has(trustedDeviceStatsCacheKey($user)))->toBeTrue();
});
