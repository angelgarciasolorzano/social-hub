<?php

declare(strict_types=1);

use App\Modules\Auth\Models\TrustedDeviceEvent;
use App\Modules\Auth\Modules\Password\Events\PasswordUpdated;
use App\Modules\User\Enums\PreferredLocale;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

it('does not expose a standalone password settings page', function (): void {
    $user = createUser();

    $this->actingAs($user)
        ->get('/setting/password')
        ->assertMethodNotAllowed();
});

it('updates the password when the current password is correct', function (): void {
    $user = createUser();
    Event::fake([PasswordUpdated::class]);

    $testResponse = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->put(route('setting.password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $testResponse
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect(Hash::check('new-password', $user->refresh()->password))
        ->toBeTrue();

    Event::assertDispatched(PasswordUpdated::class);
});

it('rejects a password update when the current password is incorrect', function (): void {
    $user = createUser();
    Event::fake([PasswordUpdated::class]);

    $testResponse = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->put(route('setting.password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $testResponse
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('profile.edit'));

    Event::assertNotDispatched(PasswordUpdated::class);
});

it('rolls back the password update when trusted device revocation fails', function (): void {
    $user = createUser();
    createTrustedDevice($user);

    Event::fake([PasswordUpdated::class]);
    TrustedDeviceEvent::creating(function (TrustedDeviceEvent $trustedDeviceEvent): never {
        throw new RuntimeException('Trusted device audit could not be recorded.');
    });

    $testResponse = $this->actingAs($user)
        ->from(route('profile.edit'))
        ->put(route('setting.password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $testResponse->assertServerError();

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();

    Event::assertNotDispatched(PasswordUpdated::class);
});

it('confirms the password change in the language of the user', function (PreferredLocale $preferredLocale): void {
    $this->actingAs(createUserPreferring($preferredLocale))
        ->from(route('profile.edit'))
        ->put(route('setting.password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('success', translatedTextIn($preferredLocale, 'setting/account-settings.messages.password_updated'));
})->with([
    'English' => [PreferredLocale::ENGLISH],
    'Spanish' => [PreferredLocale::SPANISH],
]);
