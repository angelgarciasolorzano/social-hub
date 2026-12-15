<?php

declare(strict_types=1);

use App\Modules\Auth\Models\TrustedDevice;
use App\Modules\Auth\Models\TrustedDeviceEvent;
use App\Modules\Auth\Modules\TrustedDevice\Enums\TrustedDeviceAction;

it('returns 401 to guests without permanently deleting a trusted device', function (): void {
    $trustedDevice = createTrustedDevice();
    $trustedDevice->delete();

    $this->withHeader('Accept', 'application/json')
        ->delete(route('user.trusted-devices.force-destroy', $trustedDevice), [
            'password' => 'password',
            'terms' => true,
        ])
        ->assertUnauthorized();

    expect(TrustedDevice::withTrashed()->whereKey($trustedDevice->id)->exists())->toBeTrue()
        ->and(TrustedDeviceEvent::query()->exists())->toBeFalse();
});

it('permanently deletes a revoked device and records a final Revoked event', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user, ['name' => 'Old phone']);
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->delete(route('user.trusted-devices.force-destroy', $trustedDevice), [
            'password' => 'password',
            'terms' => true,
        ]);

    $testResponse->assertRedirect()
        ->assertInertiaFlash('type', 'success');

    expect(TrustedDevice::withTrashed()->find($trustedDevice->id))->toBeNull()
        ->and(TrustedDeviceEvent::query()
            ->where('user_id', $user->id)
            ->where('device_label', 'Old phone')
            ->where('action', TrustedDeviceAction::Revoked)
            ->exists())->toBeTrue();
});

it('returns not found for a device that is not revoked', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);

    $this->actingAs($user)
        ->delete(route('user.trusted-devices.force-destroy', $trustedDevice), [
            'password' => 'password',
            'terms' => true,
        ])
        ->assertNotFound();

    expect(TrustedDevice::query()->whereKey($trustedDevice->id)->exists())->toBeTrue();
});

it('forbids permanently deleting a device that belongs to another user', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $intruder = createUser();

    $this->actingAs($intruder)
        ->delete(route('user.trusted-devices.force-destroy', $trustedDevice), [
            'password' => 'password',
            'terms' => true,
        ])
        ->assertForbidden();

    expect(TrustedDevice::withTrashed()->find($trustedDevice->id))->not->toBeNull();
});

it('rejects an incorrect password', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->delete(route('user.trusted-devices.force-destroy', $trustedDevice), [
            'password' => 'wrong-password',
            'terms' => true,
        ]);

    $testResponse->assertSessionHasErrors('password');

    expect(TrustedDevice::withTrashed()->find($trustedDevice->id))->not->toBeNull();
});

it('requires the terms to be accepted', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->delete(route('user.trusted-devices.force-destroy', $trustedDevice), [
            'password' => 'password',
            'terms' => false,
        ]);

    $testResponse->assertSessionHasErrors('terms');

    expect(TrustedDevice::withTrashed()->find($trustedDevice->id))->not->toBeNull();
});

it('returns not found for a nonexistent device', function (): void {
    $user = createUser();

    $this->actingAs($user)
        ->delete(route('user.trusted-devices.force-destroy', ['trustedDevice' => 999_999]), [
            'password' => 'password',
            'terms' => true,
        ])
        ->assertNotFound();
});
