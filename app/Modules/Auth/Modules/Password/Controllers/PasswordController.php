<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\Password\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Modules\Password\Actions\UpdatePasswordAction;
use App\Modules\Auth\Modules\Password\Events\PasswordUpdated;
use App\Modules\Auth\Modules\Password\Requests\PasswordRequest;
use App\Support\Translation\TranslatedText;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\RedirectResponse;

class PasswordController extends Controller
{
    public function update(
        PasswordRequest $passwordRequest,
        UpdatePasswordAction $updatePasswordAction,
    ): RedirectResponse {
        $user = $passwordRequest->user();

        /** @var string|null $password */
        $password = $passwordRequest->input('password');

        abort_if($user === null || $password === null, 401);

        $updatePasswordAction($user, $password, $passwordRequest);

        event(new PasswordUpdated($user));

        return Inertia::flash('success', TranslatedText::of('setting/account-settings.messages.password_updated'))->back();
    }
}
