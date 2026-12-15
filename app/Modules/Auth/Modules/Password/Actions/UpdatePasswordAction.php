<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\Password\Actions;

use App\Modules\Auth\Modules\TrustedDevice\Services\TrustedDeviceService;
use App\Modules\User\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final readonly class UpdatePasswordAction
{
    public function __construct(private TrustedDeviceService $trustedDeviceService) {}

    public function __invoke(User $user, string $password, Request $request): void
    {
        DB::transaction(function () use ($password, $request, $user): void {
            $user->update([
                'password' => Hash::make($password),
            ]);

            $this->trustedDeviceService->revokeAll($user, $request);
        });
    }
}
