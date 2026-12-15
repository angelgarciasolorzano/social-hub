<?php

declare(strict_types=1);

use App\Modules\User\Database\Factories\UserFactory;
use App\Modules\User\Models\User;
use App\Providers\HorizonServiceProvider;
use Laravel\Horizon\Horizon;

/**
 * Create an application user with the given email.
 */
function createHorizonUser(string $email): User
{
    /** @var UserFactory $factory */
    $factory = User::factory();

    return $factory->createOne(['email' => $email]);
}

beforeEach(function (): void {
    config()->set('horizon.allowed_emails', ['ops@example.com']);
});

it('lets a signed-in user whose email is allowed open the dashboard', function (string $email): void {
    $this->actingAs(createHorizonUser($email))
        ->get('/horizon')
        ->assertOk();
})->with(['same case' => 'ops@example.com', 'other case' => 'OPS@example.com']);

it('forbids the dashboard to a signed-in user whose email is not allowed', function (): void {
    $this->actingAs(createHorizonUser('someone@example.com'))
        ->get('/horizon')
        ->assertForbidden();
});

it('forbids the dashboard to a guest', function (): void {
    $this->get('/horizon')->assertForbidden();
});

it('mails the long-wait notifications to the configured address', function (): void {
    config()->set('horizon.notification_email', 'alerts@example.com');

    new HorizonServiceProvider(app())->boot();

    expect(Horizon::$email)->toBe('alerts@example.com');
});

it('leaves the notification address untouched when none is configured', function (?string $notificationEmail): void {
    Horizon::routeMailNotificationsTo('previous@example.com');
    config()->set('horizon.notification_email', $notificationEmail);

    new HorizonServiceProvider(app())->boot();

    expect(Horizon::$email)->toBe('previous@example.com');
})->with(['not configured' => null, 'empty' => '']);
