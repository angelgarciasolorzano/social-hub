<?php

declare(strict_types=1);

use App\Modules\Auth\Models\TrustedDevice;
use App\Modules\Auth\Models\TrustedDeviceEvent;
use App\Modules\Auth\Modules\TrustedDevice\Enums\TrustedDeviceAction;
use App\Modules\User\Enums\PreferredLocale;

it('returns 401 to guests without reactivating a trusted device', function (): void {
    $trustedDevice = createTrustedDevice();
    $trustedDevice->delete();

    $this->withHeader('Accept', 'application/json')
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), ['otp_code' => '123456'])
        ->assertUnauthorized();

    expect($trustedDevice->refresh()->deleted_at)->not->toBeNull()
        ->and(TrustedDeviceEvent::query()
            ->where('user_id', $trustedDevice->user_id)
            ->where('action', TrustedDeviceAction::Reactivated)
            ->exists())
        ->toBeFalse();
});

it('reactivates a revoked device with a valid TOTP code', function (): void {
    $user = createUserWithTwoFactor();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), [
            'otp_code' => validOtpFor($user),
        ]);

    $testResponse->assertRedirect();
    $testResponse->assertInertiaFlash('type', 'success');

    $trustedDevice->refresh();

    expect($trustedDevice->deleted_at)->toBeNull()
        ->and($trustedDevice->isActive())->toBeTrue()
        ->and(TrustedDeviceEvent::query()
            ->where('user_id', $user->id)
            ->where('action', TrustedDeviceAction::Reactivated)
            ->exists())
        ->toBeTrue();
});

it('reactivates a revoked device with a valid recovery code and consumes it', function (): void {
    $user = createUserWithRecoveryCodes('abcde12345-fghij67890', 'klmno12345-pqrst67890');
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), [
            'otp_code' => 'abcde12345-fghij67890',
        ]);

    $testResponse->assertRedirect();
    $testResponse->assertInertiaFlash('type', 'success');

    expect($trustedDevice->refresh()->deleted_at)->toBeNull()
        ->and($user->refresh()->recoveryCodes())->toBe(['klmno12345-pqrst67890']);
});

it('does not accept the same recovery code to reactivate a second device', function (): void {
    $user = createUserWithRecoveryCodes('abcde12345-fghij67890');
    $trustedDevice = createTrustedDevice($user);
    $secondDevice = createTrustedDevice($user);
    $trustedDevice->delete();
    $secondDevice->delete();

    $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), ['otp_code' => 'abcde12345-fghij67890']);

    $testResponse = $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $secondDevice), ['otp_code' => 'abcde12345-fghij67890']);

    $testResponse->assertSessionHasErrors(['otp_code' => translatedTextIn(PreferredLocale::ENGLISH, 'setting/trusted-devices.validation.code_incorrect')]);

    expect($trustedDevice->refresh()->deleted_at)->toBeNull()
        ->and($secondDevice->refresh()->deleted_at)->not->toBeNull();
});

it('rejects a recovery code that belongs to another user without consuming it', function (): void {
    $owner = createUserWithRecoveryCodes('abcde12345-fghij67890');
    $user = createUserWithTwoFactor();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), ['otp_code' => 'abcde12345-fghij67890']);

    $testResponse->assertSessionHasErrors('otp_code');

    expect($trustedDevice->refresh()->deleted_at)->not->toBeNull()
        ->and($owner->refresh()->recoveryCodes())->toBe(['abcde12345-fghij67890']);
});

it('rejects the reactivation when two-factor is disabled', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), ['otp_code' => '123456']);

    $testResponse->assertSessionHasErrors('two_factor');

    expect($trustedDevice->refresh()->deleted_at)->not->toBeNull();
});

it('answers a wrong code with a fixed message that does not echo the submitted code', function (): void {
    $user = createUserWithTwoFactor();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), ['otp_code' => invalidOtpFor($user)]);

    $testResponse->assertSessionHasErrors(['otp_code' => translatedTextIn(PreferredLocale::ENGLISH, 'setting/trusted-devices.validation.code_incorrect')]);
});

it('rejects a malformed otp code', function (): void {
    $user = createUserWithTwoFactor();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), ['otp_code' => 'abcdef'])
        ->assertSessionHasErrors('otp_code');
});

it('returns not found for a device that is not revoked', function (): void {
    $user = createUserWithTwoFactor();
    $trustedDevice = createTrustedDevice($user);

    $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), [
            'otp_code' => validOtpFor($user),
        ])
        ->assertNotFound();
});

it('forbids reactivating a device that belongs to another user', function (): void {
    $user = createUser();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $intruder = createUserWithTwoFactor();

    $this->actingAs($intruder)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), [
            'otp_code' => validOtpFor($intruder),
        ])
        ->assertForbidden();

    expect($trustedDevice->refresh()->deleted_at)->not->toBeNull();
});

it('drops an active duplicate with the same fingerprint and records it as Revoked', function (): void {
    $user = createUserWithTwoFactor();

    $duplicate = createTrustedDevice($user, [...trustedDeviceFingerprint(), 'name' => 'Duplicate device']);
    $trustedDevice = createTrustedDevice($user, trustedDeviceFingerprint());
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), [
            'otp_code' => validOtpFor($user),
        ]);

    $testResponse->assertInertiaFlash('type', 'success');

    expect(TrustedDevice::withTrashed()->find($duplicate->id))->toBeNull()
        ->and(TrustedDeviceEvent::query()
            ->where('user_id', $user->id)
            ->where('device_label', 'Duplicate device')
            ->where('action', TrustedDeviceAction::Revoked)
            ->exists())->toBeTrue()
        ->and($trustedDevice->refresh()->deleted_at)->toBeNull();
});

it('queues a cookie whose hash matches the regenerated token_hash', function (): void {
    $user = createUserWithTwoFactor();
    $trustedDevice = createTrustedDevice($user, ['token_hash' => hash('sha256', 'old-token')]);
    $trustedDevice->delete();

    $testResponse = $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), [
            'otp_code' => validOtpFor($user),
        ]);

    $cookie = $testResponse->getCookie('trusted_device');

    expect($cookie)->not->toBeNull()
        ->and($trustedDevice->refresh()->token_hash)
        ->toBe(hash('sha256', (string) $cookie?->getValue()))
        ->not->toBe(hash('sha256', 'old-token'));
});

it('answers a wrong code in the language of the user', function (PreferredLocale $preferredLocale): void {
    $user = createUserWithTwoFactor();
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();
    $trustedDevice = createTrustedDevice($user);
    $trustedDevice->delete();

    $this->actingAs($user)
        ->post(route('user.trusted-devices.reactivate', $trustedDevice), ['otp_code' => invalidOtpFor($user)])
        ->assertSessionHasErrors([
            'otp_code' => translatedTextIn($preferredLocale, 'setting/trusted-devices.validation.code_incorrect'),
        ]);
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);
