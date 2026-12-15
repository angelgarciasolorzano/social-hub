<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\Password\Services;

use App\Modules\Auth\Modules\Password\Requests\PasswordNewRequest;
use App\Modules\Auth\Modules\Password\Requests\PasswordRequest;
use App\Modules\Auth\Modules\TrustedDevice\Services\TrustedDeviceService;
use App\Modules\User\Models\User;

final readonly class PasswordTrustedDeviceRevoker
{
    public function __construct(
        private TrustedDeviceService $trustedDeviceService,
    ) {}

    public function revokeAll(User $user, PasswordRequest|PasswordNewRequest $passwordRequest): int
    {
        return $this->trustedDeviceService->revokeAll($user, $passwordRequest);
    }
}
