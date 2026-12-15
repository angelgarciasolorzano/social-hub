<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\TrustedDevice\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Models\TrustedDevice;
use App\Modules\Auth\Modules\TrustedDevice\Concerns\MintsTrustedDeviceToken;
use App\Modules\Auth\Modules\TrustedDevice\Enums\TrustedDeviceOperationResult;
use App\Modules\Auth\Modules\TrustedDevice\Requests\TrustedDeviceDestroyAllRequest;
use App\Modules\Auth\Modules\TrustedDevice\Requests\TrustedDeviceDestroyForceRequest;
use App\Modules\Auth\Modules\TrustedDevice\Requests\TrustedDeviceDestroyRequest;
use App\Modules\Auth\Modules\TrustedDevice\Requests\TrustedDeviceReactivateRequest;
use App\Modules\Auth\Modules\TrustedDevice\Requests\TrustedDeviceRenewRequest;
use App\Modules\Auth\Modules\TrustedDevice\Requests\TrustedDeviceStoreRequest;
use App\Modules\Auth\Modules\TrustedDevice\Requests\TrustedDeviceUpdateRequest;
use App\Modules\Auth\Modules\TrustedDevice\Services\TrustedDeviceService;
use App\Modules\User\Models\User;
use DeviceDetector\DeviceDetector;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\RedirectResponse;

class TrustedDeviceController extends Controller
{
    use MintsTrustedDeviceToken;

    public function __construct(private readonly TrustedDeviceService $trustedDeviceService) {}

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }

    #[Authorize('update', 'trustedDevice')]
    public function update(TrustedDeviceUpdateRequest $trustedDeviceUpdateRequest, TrustedDevice $trustedDevice): RedirectResponse
    {
        $user = $this->authenticatedUser($trustedDeviceUpdateRequest);

        $this->trustedDeviceService->rename(
            $user,
            $trustedDevice,
            $trustedDeviceUpdateRequest->string('name')->toString(),
            $trustedDeviceUpdateRequest,
        );

        return Inertia::flash(TrustedDeviceOperationResult::Renamed->payload())->back();
    }

    #[Authorize('update', 'trustedDevice')]
    public function renew(TrustedDeviceRenewRequest $trustedDeviceRenewRequest, TrustedDevice $trustedDevice): RedirectResponse
    {
        $user = $this->authenticatedUser($trustedDeviceRenewRequest);

        $trustedDeviceOperationResult = $this->trustedDeviceService->renew($user, $trustedDevice, $trustedDeviceRenewRequest);

        return Inertia::flash($trustedDeviceOperationResult->payload())->back();
    }

    public function store(TrustedDeviceStoreRequest $trustedDeviceStoreRequest): RedirectResponse
    {
        $user = $this->authenticatedUser($trustedDeviceStoreRequest);

        /** @var DeviceDetector $deviceDetector */
        $deviceDetector = resolve(DeviceDetector::class);

        $token = $this->mintToken();

        $trustedDeviceOperationResult = $this->trustedDeviceService->register(
            $user,
            $deviceDetector,
            $trustedDeviceStoreRequest,
            $token['hash'],
            $trustedDeviceStoreRequest->string('name')->toString(),
        );

        if ($trustedDeviceOperationResult->isSuccessful()) {
            $this->queueTrustedDeviceCookie($token['token']);
        }

        return Inertia::flash($trustedDeviceOperationResult->payload())->back();
    }

    #[Authorize('delete', 'trustedDevice')]
    public function destroy(TrustedDeviceDestroyRequest $trustedDeviceDestroyRequest, TrustedDevice $trustedDevice): RedirectResponse
    {
        $user = $this->authenticatedUser($trustedDeviceDestroyRequest);

        $this->trustedDeviceService->revoke($user, $trustedDevice, $trustedDeviceDestroyRequest);

        return Inertia::flash(TrustedDeviceOperationResult::Revoked->payload())->back();
    }

    public function destroyAll(TrustedDeviceDestroyAllRequest $trustedDeviceDestroyAllRequest): RedirectResponse
    {
        $user = $this->authenticatedUser($trustedDeviceDestroyAllRequest);

        $this->trustedDeviceService->revokeAll($user, $trustedDeviceDestroyAllRequest);

        return Inertia::flash(TrustedDeviceOperationResult::RevokedAll->payload())->back();
    }

    #[Authorize('restore', 'trustedDevice')]
    public function reactivate(TrustedDeviceReactivateRequest $trustedDeviceReactivateRequest, TrustedDevice $trustedDevice): RedirectResponse
    {
        $user = $this->authenticatedUser($trustedDeviceReactivateRequest);
        abort_if($trustedDevice->deleted_at === null, 404);

        $newToken = $this->trustedDeviceService->reactivate(
            $user,
            $trustedDevice,
            $trustedDeviceReactivateRequest->string('otp_code')->toString(),
            $trustedDeviceReactivateRequest,
        );

        $this->queueTrustedDeviceCookie($newToken);

        return Inertia::flash(TrustedDeviceOperationResult::Reactivated->payload())->back();
    }

    #[Authorize('forceDelete', 'trustedDevice')]
    public function forceDestroy(TrustedDeviceDestroyForceRequest $trustedDeviceDestroyForceRequest, TrustedDevice $trustedDevice): RedirectResponse
    {
        $user = $this->authenticatedUser($trustedDeviceDestroyForceRequest);
        abort_if($trustedDevice->deleted_at === null, 404);

        $this->trustedDeviceService->forceDelete($user, $trustedDevice, $trustedDeviceDestroyForceRequest);

        return Inertia::flash(TrustedDeviceOperationResult::ForceDeleted->payload())->back();
    }
}
