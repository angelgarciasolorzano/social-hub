<?php

declare(strict_types=1);

namespace App\Modules\User\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Post\Models\Post;
use App\Modules\User\Enums\UserImageType;
use App\Modules\User\Events\AccountDeleted;
use App\Modules\User\Events\AccountImageUpdated;
use App\Modules\User\Events\AccountUpdated;
use App\Modules\User\Models\User;
use App\Modules\User\Requests\UserImageUpdateRequest;
use App\Modules\User\Requests\UserUpdateRequest;
use Illuminate\Http\RedirectResponse as HttpRedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileDoesNotExist;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Symfony\Component\HttpFoundation\RedirectResponse;

class UserController extends Controller
{
    private function getAuthenticatedUser(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 401);

        return $user;
    }

    public function update(UserUpdateRequest $userUpdateRequest): RedirectResponse
    {
        $user = $this->getAuthenticatedUser();

        $user->fill($userUpdateRequest->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($user->wasChanged()) {
            event(AccountUpdated::fromSavedChanges($user));
        }

        return Inertia::flash([
            'type' => 'success',
            'message' => 'Datos actualizados correctamente.',
        ])->back();
    }

    public function destroy(Request $request): HttpRedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $this->getAuthenticatedUser();

        Auth::logout();

        DB::transaction(function () use ($user): void {
            $user->posts()->lazyById()->each(fn (Post $post) => $post->deleteWithEngagement());

            $user->delete();
        });

        event(new AccountDeleted($user));

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function updateImage(UserImageUpdateRequest $userImageUpdateRequest, UserImageType $userImageType): RedirectResponse
    {
        $user = $this->getAuthenticatedUser();

        try {
            $user->addMediaFromRequest($userImageType->value())->toMediaCollection($userImageType->value());
        } catch (FileDoesNotExist|FileIsTooBig) {
            return Inertia::flash([
                'type' => 'error',
                'message' => $userImageType->errorMessage(),
            ])->back();
        }

        event(new AccountImageUpdated($user, $userImageType));

        return Inertia::flash([
            'type' => 'success',
            'message' => $userImageType->successMessage(),
        ])->back();
    }
}
