<?php

declare(strict_types=1);

use App\Modules\Auth\Modules\Login\Controllers\LoginSessionController;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;

it('keeps login and logout routes bound to the migrated auth controller', function (): void {
    /** @var array<string, array{uri: string, methods: list<string>, action: string, middleware: list<string>}> $expectedRouteContracts */
    $expectedRouteContracts = [
        'login' => [
            'uri' => 'login',
            'methods' => ['GET', 'HEAD'],
            'action' => LoginSessionController::class.'@create',
            'middleware' => ['web', 'guest'],
        ],
        'login.store' => [
            'uri' => 'login',
            'methods' => ['POST'],
            'action' => LoginSessionController::class.'@store',
            'middleware' => ['web', 'guest'],
        ],
        'logout' => [
            'uri' => 'logout',
            'methods' => ['POST'],
            'action' => LoginSessionController::class.'@destroy',
            'middleware' => ['web', 'auth'],
        ],
    ];

    $routeCollection = Route::getRoutes();

    foreach ($expectedRouteContracts as $routeName => $expectedRouteContract) {
        $route = $routeCollection->getByName($routeName);

        expect([
            'name' => $route?->getName(),
            'uri' => $route?->uri(),
            'methods' => $route?->methods(),
            'action' => $route?->getActionName(),
            'middleware' => $route?->gatherMiddleware(),
        ])->toBe([
            'name' => $routeName,
            ...$expectedRouteContract,
        ]);
    }
});

it('renders the login page with reset-password availability and status', function (): void {
    $statusMessage = 'Check your inbox.';

    $testResponse = $this->withSession(['status' => $statusMessage])
        ->get(route('login'));

    $testResponse->assertInertia(fn (Assert $assert): Assert => $assert
        ->component('auth/login/Login')
        ->where('canResetPassword', true)
        ->where('status', $statusMessage));
});

it('authenticates a user with valid credentials and redirects home', function (): void {
    $user = createUser();

    $testResponse = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $testResponse->assertRedirect(route('home', absolute: false));
});

it('does not redirect a web login to the admin panel after an unauthenticated panel request', function (): void {
    $user = createUser();

    $this->get('/admin')->assertRedirect('/admin/login');

    $testResponse = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user, 'web');
    $testResponse->assertRedirect(route('home', absolute: false));
});

it('preserves a web intended destination after login', function (): void {
    $user = createUser();
    $intendedUrl = route('profile.index', absolute: false);

    $testResponse = $this->withSession(['url.intended' => $intendedUrl])
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

    $testResponse->assertRedirect($intendedUrl);
});

it('keeps guests unauthenticated when login credentials are invalid', function (bool $existingAccount): void {
    $email = 'missing-login@example.test';
    $password = 'password';

    if ($existingAccount) {
        $user = createUser();
        $email = $user->email;
        $password = 'wrong-password';
    }

    $testResponse = $this->post(route('login.store'), [
        'email' => $email,
        'password' => $password,
    ]);

    $testResponse->assertSessionHasErrors('email');
    $this->assertGuest();
})->with([
    'wrong password for an existing account' => [true],
    'email without an account' => [false],
]);

it('logs out the authenticated user and redirects to the root path', function (): void {
    $user = createUser();

    $testResponse = $this->actingAs($user)->post(route('logout'));

    $this->assertGuest();
    $testResponse->assertRedirect('/');
});

it('redirects users with two-factor authentication enabled to the challenge', function (): void {
    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = createUser();

    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $testResponse = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $testResponse->assertRedirect(route('two-factor.login'));
    $testResponse->assertSessionHas('login.id', $user->id);
    $this->assertGuest();
});

it('does not carry an admin intended destination into the web two-factor challenge', function (): void {
    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = createUser();

    $user->forceFill([
        'two_factor_secret' => encrypt('test-secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->get('/admin')->assertRedirect('/admin/login');

    $testResponse = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $testResponse->assertRedirect(route('two-factor.login'))
        ->assertSessionMissing('url.intended');
});

it('blocks the sixth login attempt after five invalid credentials', function (): void {
    $user = createUser();
    $user->forceFill(['email' => 'login-throttle@example.test'])->save();
    $throttleKey = "user:{$user->id}|127.0.0.1";

    RateLimiter::clear($throttleKey);
    Event::fake([Lockout::class]);

    foreach (range(1, 5) as $attemptNumber) {
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    expect(RateLimiter::attempts($throttleKey))->toBe(5);

    $testResponse = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $testResponse->assertSessionHasErrors('email');

    Event::assertDispatched(Lockout::class);
    $this->assertGuest();
});

it('counts the attempts of an account together, however its email is spelled', function (): void {
    $user = createUser();
    $user->forceFill(['email' => 'spelling@example.test'])->save();

    foreach (['spelling@example.test', 'SPELLING@example.test', 'spëlling@example.test', 'sℙelling@example.test', 'spelliℕg@example.test'] as $email) {
        $this->post(route('login.store'), ['email' => $email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    expect(RateLimiter::attempts("user:{$user->id}|127.0.0.1"))->toBe(5);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('limits the attempts with an email that has no account', function (): void {
    foreach (range(1, 5) as $attemptNumber) {
        $this->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    Event::fake([Lockout::class]);

    $this->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');

    Event::assertDispatched(Lockout::class);
});

it('takes the same time to reject a wrong password and an email without an account', function (string $email): void {
    Sleep::fake();
    createUser()->forceFill(['email' => 'registered@example.test'])->save();

    $this->post(route('login.store'), ['email' => $email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    Sleep::assertSleptTimes(1);
})->with([
    'wrong password' => ['registered@example.test'],
    'no account' => ['nobody@example.test'],
]);

it('hashes the password even when the email has no account', function (): void {
    Hash::shouldReceive('make')->once()->with('wrong-password')->andReturn('hashed-password');

    $this->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
});

it('does not delay a successful login', function (): void {
    Sleep::fake();
    $user = createUser();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
    Sleep::assertNeverSlept();
});

it('clears the failed-attempt counter after a successful login', function (): void {
    $user = createUser();
    $user->forceFill(['email' => 'login-counter@example.test'])->save();
    $throttleKey = "user:{$user->id}|127.0.0.1";

    RateLimiter::clear($throttleKey);
    RateLimiter::increment($throttleKey, amount: 4);

    $testResponse = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
    $testResponse->assertRedirect(route('home', absolute: false));

    expect(RateLimiter::attempts($throttleKey))->toBe(0);
});
