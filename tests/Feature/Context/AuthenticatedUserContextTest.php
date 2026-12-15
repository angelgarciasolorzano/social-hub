<?php

declare(strict_types=1);

use App\Modules\User\Database\Factories\UserFactory;
use App\Modules\User\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Context::flush();
});

it('adds the authenticated user and their guard to the context', function (string $guard): void {
    /** @var UserFactory $factory */
    $factory = User::factory();
    $user = $factory->createOne();

    Auth::guard($guard)->setUser($user);

    expect(Context::get('user_id'))->toBe($user->getKey())
        ->and(Context::get('guard'))->toBe($guard);
})->with(['application' => 'web', 'admin panel' => 'admin']);

it('leaves no user in the context of a guest request', function (): void {
    Route::get('/context-probe/guest', static fn (): array => [
        'has_user_id' => Context::has('user_id'),
        'has_guard' => Context::has('guard'),
    ]);

    $this->getJson('/context-probe/guest')
        ->assertOk()
        ->assertExactJson(['has_user_id' => false, 'has_guard' => false]);
});
