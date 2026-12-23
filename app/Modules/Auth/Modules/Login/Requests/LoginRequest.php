<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\Login\Requests;

use App\Modules\User\Enums\AccountStatus;
use App\Modules\User\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * The least time a rejected login takes, in microseconds; the same default as Laravel and Fortify.
     */
    private const int TIMEBOX_DURATION = 200_000;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Validate the request's credentials and return the user without logging them in.
     * A suspended account is rejected only after its password matched, so the
     * message never reveals the status to someone who does not know the password.
     * Every rejection takes the same time, so it does not reveal whether the email is registered either.
     *
     * @throws ValidationException
     */
    public function validateCredentials(): User
    {
        return resolve(Timebox::class)->call(function (Timebox $timebox): User {
            /** @var User|null $user */
            $user = Auth::getProvider()->retrieveByCredentials($this->only('email', 'password'));
            $throttleKey = $this->throttleKey($user);

            $this->ensureIsNotRateLimited($throttleKey);

            if (! $this->passwordMatches($user)) {
                RateLimiter::increment($throttleKey);

                event(new Failed('web', $user, $this->only('email')));

                throw ValidationException::withMessages([
                    'email' => __('auth.failed'),
                ]);
            }

            RateLimiter::clear($throttleKey);
            $timebox->returnEarly();

            if ($user->isSuspended()) {
                throw ValidationException::withMessages([
                    'email' => AccountStatus::SUSPENDED_LOGIN_MESSAGE,
                ]);
            }

            return $user;
        }, config()->integer('auth.timebox_duration', self::TIMEBOX_DURATION));
    }

    /**
     * Whether the password is the user's. An email without an account hashes the password anyway: where hashing takes
     * longer than the timebox, answering without that work would reveal that the email is not registered.
     *
     * @phpstan-assert-if-true User $user
     */
    private function passwordMatches(?User $user): bool
    {
        if (! $user instanceof User) {
            Hash::make($this->string('password')->value());

            return false;
        }

        return Auth::getProvider()->validateCredentials($user, $this->only('password'));
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(string $throttleKey): void
    {
        if (! RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($throttleKey);

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * The key that counts the failed attempts from this IP address: by account when the email belongs to one, because
     * the database finds the same account for several spellings of its email, and by the email itself otherwise.
     */
    private function throttleKey(?User $user): string
    {
        if ($user instanceof User) {
            return "user:{$user->id}|{$this->ip()}";
        }

        return $this->string('email')
            ->lower()
            ->append('|'.$this->ip())
            ->transliterate()
            ->value();
    }
}
