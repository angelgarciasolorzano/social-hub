<?php

declare(strict_types=1);

use App\Modules\Auth\Models\TrustedDevice;
use App\Modules\Auth\Models\TrustedDeviceEvent;
use App\Modules\Auth\Modules\TrustedDevice\Enums\TrustedDeviceAction;
use App\Modules\User\Enums\PreferredLocale;
use App\Modules\User\Models\User;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Register the current device as the given user, sending a deterministic Chrome/Windows User-Agent.
 *
 * @param  array<string, mixed>  $data
 * @return TestResponse<Response>
 */
function storeTrustedDeviceAs(TestCase $testCase, User $user, array $data = []): TestResponse
{
    return $testCase->actingAs($user)
        ->withHeader('User-Agent', chromeWindowsUserAgent())
        ->post(route('user.trusted-devices.store'), $data);
}

it('returns 401 to guests without registering a trusted device', function (): void {
    $this->withHeader('Accept', 'application/json')
        ->post(route('user.trusted-devices.store'), [
            'name' => 'Personal laptop',
            'otp_code' => '123456',
        ])
        ->assertUnauthorized();

    expect(TrustedDevice::query()->exists())->toBeFalse()
        ->and(TrustedDeviceEvent::query()->exists())->toBeFalse();
});

it('rejects the registration without creating anything when two-factor is disabled or pending', function (bool $hasPendingSecret): void {
    $user = $hasPendingSecret ? createUserWithTwoFactor() : createUser();

    if ($hasPendingSecret) {
        $user->forceFill(['two_factor_confirmed_at' => null])->save();
    }

    $otp = $hasPendingSecret ? validOtpFor($user) : '123456';

    $testResponse = storeTrustedDeviceAs($this, $user, ['otp_code' => $otp]);

    $testResponse->assertSessionHasErrors('two_factor')
        ->assertCookieMissing('trusted_device');

    expect(TrustedDevice::withTrashed()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(TrustedDeviceEvent::query()->where('user_id', $user->id)->exists())->toBeFalse();
})->with([
    'two-factor disabled' => [false],
    'pending secret' => [true],
]);

it('does not ask for the OTP code when two-factor is not confirmed', function (): void {
    $testResponse = storeTrustedDeviceAs($this, createUser());

    $testResponse->assertSessionHasErrors('two_factor')
        ->assertSessionDoesntHaveErrors('otp_code');
});

it('rejects a missing, wrong or recovery-format OTP code without creating anything', function (string $submittedCode): void {
    $user = createUserWithTwoFactor();
    $payload = match ($submittedCode) {
        'missing' => [],
        'wrong' => ['otp_code' => invalidOtpFor($user)],
        'recovery-format' => ['otp_code' => 'abcde12345-fghij67890'],
        default => throw new InvalidArgumentException("Unknown submitted code '{$submittedCode}'."),
    };

    $testResponse = storeTrustedDeviceAs($this, $user, $payload);

    $testResponse->assertSessionHasErrors('otp_code')
        ->assertCookieMissing('trusted_device');

    expect(TrustedDevice::withTrashed()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(TrustedDeviceEvent::query()->where('user_id', $user->id)->exists())->toBeFalse();
})->with([
    'missing code' => ['missing'],
    'wrong code' => ['wrong'],
    'recovery-format code' => ['recovery-format'],
]);

it('answers a wrong OTP code with a fixed message that does not echo the submitted code', function (): void {
    $user = createUserWithTwoFactor();

    $testResponse = storeTrustedDeviceAs($this, $user, ['otp_code' => invalidOtpFor($user)]);

    $testResponse->assertSessionHasErrors(['otp_code' => translatedTextIn(PreferredLocale::ENGLISH, 'setting/trusted-devices.validation.code_incorrect')]);
});

it('creates a trusted device with an inferred name and issues the cookie when the OTP is valid', function (): void {
    $user = createUserWithTwoFactor();

    $testResponse = storeTrustedDeviceAs($this, $user, ['otp_code' => validOtpFor($user)]);

    $testResponse->assertRedirect();
    $testResponse->assertInertiaFlash('type', 'success');
    $testResponse->assertCookie('trusted_device');

    $trustedDevice = TrustedDevice::query()->where('user_id', $user->id)->sole();

    expect($trustedDevice->name)->not->toBeEmpty()
        ->and($trustedDevice->user_agent)->toBe(chromeWindowsUserAgent())
        ->and($trustedDevice->os_name)->toBe('Windows')
        ->and($trustedDevice->is_mobile)->toBeFalse()
        ->and($trustedDevice->isActive())->toBeTrue()
        ->and(TrustedDeviceEvent::query()
            ->where('user_id', $user->id)
            ->where('action', TrustedDeviceAction::Created)
            ->exists())
        ->toBeTrue();
});

it('accepts a custom device name', function (): void {
    $user = createUserWithTwoFactor();

    storeTrustedDeviceAs($this, $user, ['name' => 'Mi laptop personal', 'otp_code' => validOtpFor($user)]);

    expect(TrustedDevice::query()->where('user_id', $user->id)->sole()->name)
        ->toBe('Mi laptop personal');
});

it('rejects a name longer than 50 characters', function (): void {
    $user = createUserWithTwoFactor();

    $testResponse = storeTrustedDeviceAs($this, $user, ['name' => str_repeat('a', 51), 'otp_code' => validOtpFor($user)]);

    $testResponse->assertSessionHasErrors('name');

    expect(TrustedDevice::query()->where('user_id', $user->id)->count())->toBe(0);
});

it('does not create a duplicate when an active device with the same fingerprint already exists', function (): void {
    $user = createUserWithTwoFactor();
    createTrustedDevice($user, [
        'user_agent' => chromeWindowsUserAgent(),
        'os_name' => 'Windows',
        'ip' => '127.0.0.1',
    ]);

    $testResponse = storeTrustedDeviceAs($this, $user, ['otp_code' => validOtpFor($user)]);

    $testResponse->assertInertiaFlash('type', 'error');
    $testResponse->assertCookieMissing('trusted_device');

    expect(TrustedDevice::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(TrustedDeviceEvent::query()
            ->where('user_id', $user->id)
            ->where('action', TrustedDeviceAction::Created)
            ->exists())->toBeFalse();
});

it('reports a revoked duplicate as needing reactivation instead of creating a new device', function (): void {
    $user = createUserWithTwoFactor();
    $otp = validOtpFor($user);

    storeTrustedDeviceAs($this, $user, ['otp_code' => $otp]);
    allowOtpReuse($user);

    TrustedDevice::query()->where('user_id', $user->id)->sole()->delete();

    $testResponse = storeTrustedDeviceAs($this, $user, ['otp_code' => $otp]);

    $testResponse->assertInertiaFlash('type', 'error');

    expect(TrustedDevice::withTrashed()->where('user_id', $user->id)->count())->toBe(1)
        ->and(TrustedDevice::query()->where('user_id', $user->id)->count())->toBe(0);
});

it('answers a wrong OTP code in the language of the user', function (PreferredLocale $preferredLocale): void {
    $user = createUserWithTwoFactor();
    $user->forceFill(['preferred_locale' => $preferredLocale])->save();

    storeTrustedDeviceAs($this, $user, ['otp_code' => invalidOtpFor($user)])
        ->assertSessionHasErrors([
            'otp_code' => translatedTextIn($preferredLocale, 'setting/trusted-devices.validation.code_incorrect'),
        ]);
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);
