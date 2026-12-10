<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\Password\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Modules\Password\Events\PasswordUpdated;
use App\Modules\Auth\Modules\Password\Requests\PasswordRequest;
use App\Modules\Auth\Modules\Password\Services\PasswordTrustedDeviceRevoker;
use App\Support\Translation\TranslatedText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\RedirectResponse;

class PasswordController extends Controller
{
    public function update(
        PasswordRequest $passwordRequest,
        PasswordTrustedDeviceRevoker $passwordTrustedDeviceRevoker,
    ): RedirectResponse {
        $user = $passwordRequest->user();

        /** @var string|null $password */
        $password = $passwordRequest->input('password');

        abort_if($user === null || $password === null, 401);

        DB::transaction(function () use ($password, $passwordRequest, $passwordTrustedDeviceRevoker, $user): void {
            $user->update([
                'password' => Hash::make($password),
            ]);

            $passwordTrustedDeviceRevoker->revokeAll($user, $passwordRequest);
        });

        event(new PasswordUpdated($user));

        return Inertia::flash('success', TranslatedText::of('setting/account-settings.messages.password_updated'))->back();
    }
}
