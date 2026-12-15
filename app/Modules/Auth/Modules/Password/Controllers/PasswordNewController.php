<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\Password\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Modules\Password\Actions\ResetPasswordAction;
use App\Modules\Auth\Modules\Password\Requests\PasswordNewRequest;
use App\Modules\User\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordNewController extends Controller
{
    /**
     * Show the password reset page.
     *
     * @param  Request&object{email: string}  $request
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/password/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
        ]);
    }

    /**
     * Handle an incoming new password request.
     */
    public function store(
        PasswordNewRequest $passwordNewRequest,
        ResetPasswordAction $resetPasswordAction,
    ): RedirectResponse {
        /** @var string $status */
        $status = Password::reset(
            $passwordNewRequest->only(
                'email', 'password', 'password_confirmation', 'token'
            ), function (User $user, string $password) use ($passwordNewRequest, $resetPasswordAction): void {
                $resetPasswordAction($user, $password, $passwordNewRequest);

                event(new PasswordReset($user));
            });

        if ($status === Password::PASSWORD_RESET) {
            return to_route('login')->with('status', __($status));
        }

        throw ValidationException::withMessages([
            'email' => [__($status)],
        ]);
    }
}
