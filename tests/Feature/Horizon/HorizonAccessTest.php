<?php

declare(strict_types=1);

use App\Providers\HorizonServiceProvider;
use App\User\Models\User;
use Laravel\Horizon\Horizon;

beforeEach(function (): void {
    config()->set('horizon.allowed_emails', ['ops@example.com']);
});

it('lets a signed-in user whose email is allowed open the dashboard', function (string $email): void {
    $this->actingAs(User::factory()->create(['email' => $email]))
        ->get('/horizon')
        ->assertOk();
})->with(['same case' => 'ops@example.com', 'other case' => 'OPS@example.com']);

it('forbids the dashboard to a signed-in user whose email is not allowed', function (): void {
    $this->actingAs(User::factory()->create(['email' => 'someone@example.com']))
        ->get('/horizon')
        ->assertForbidden();
});

it('forbids the dashboard to a guest', function (): void {
    $this->get('/horizon')->assertForbidden();
});

it('mails the long-wait notifications only when an address is configured', function (?string $notificationEmail): void {
    Horizon::$email = null;
    config()->set('horizon.notification_email', $notificationEmail);

    new HorizonServiceProvider(app())->boot();

    expect(Horizon::$email)->toBe($notificationEmail === '' ? null : $notificationEmail);
})->with(['configured' => 'alerts@example.com', 'not configured' => null, 'empty' => '']);
