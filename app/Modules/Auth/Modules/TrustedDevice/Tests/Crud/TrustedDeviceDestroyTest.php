<?php

declare(strict_types=1);

use App\Modules\Auth\Models\TrustedDevice;
use App\Modules\Auth\Models\TrustedDeviceEvent;
use App\Modules\Auth\Modules\TrustedDevice\Enums\TrustedDeviceAction;

it('returns 401 to guests without revoking a trusted device', function (): void {
    $trustedDevice = createTrustedDevice();

    $this->withHeader('Accept', 'application/json')
        ->delete(route('user.trusted-devices.destroy', $trustedDevice), [
            'password' => 'password',
            'terms' => true,
        ])
        ->assertUnauthorized();

    $this->assertNotSoftDeleted($trustedDevice);

    expect(TrustedDeviceEvent::query()->exists())->toBeFalse();
});

it('soft deletes the device and records a Revoked event', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);

    $testResponse = $this->actingAs($user)
        ->delete(route('user.trusted-devices.destroy', $trustedDevice), [
            'password' => 'password',
            'terms' => true,
        ]);

    $testResponse->assertRedirect()
        ->assertInertiaFlash('type', 'success');

    expect(TrustedDevice::withTrashed()->find($trustedDevice->id)?->deleted_at)->not->toBeNull()
        ->and(TrustedDevice::query()->whereKey($trustedDevice->id)->exists())->toBeFalse()
        ->and(TrustedDeviceEvent::query()
            ->where('user_id', $user->id)
            ->where('action', TrustedDeviceAction::Revoked)
            ->exists())
        ->toBeTrue();
});

it('forbids revoking a device that belongs to another user', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);

    $intruder = createUser();

    $this->actingAs($intruder)
        ->delete(route('user.trusted-devices.destroy', $trustedDevice), [
            'password' => 'password',
            'terms' => true,
        ])
        ->assertForbidden();

    expect($trustedDevice->fresh()?->deleted_at)->toBeNull();
});

it('rejects an incorrect password', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);

    $testResponse = $this->actingAs($user)
        ->delete(route('user.trusted-devices.destroy', $trustedDevice), [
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
        ->delete(route('user.trusted-devices.destroy', $trustedDevice), [
            'password' => 'password',
            'terms' => false,
        ]);

    $testResponse->assertSessionHasErrors('terms');

    expect($trustedDevice->fresh()?->deleted_at)->toBeNull();
});

it('returns not found for a nonexistent device', function (): void {
    $user = createUser();

    $this->actingAs($user)
        ->delete(route('user.trusted-devices.destroy', ['trustedDevice' => 999_999]), [
            'password' => 'password',
            'terms' => true,
        ])
        ->assertNotFound();
});
