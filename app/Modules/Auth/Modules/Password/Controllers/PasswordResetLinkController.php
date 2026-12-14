<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\Password\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Modules\Password\Requests\PasswordResetLinkRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    /**
     * Show the password reset link request page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/password/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Handle an incoming password reset link request.
     */
    public function store(PasswordResetLinkRequest $passwordResetLinkRequest): RedirectResponse
    {
        Password::sendResetLink($passwordResetLinkRequest->only('email'));

        return back()->with(
            'status',
            __('messages.A reset link will be sent if the account exists.'),
        );
    }
}
