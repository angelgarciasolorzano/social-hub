<?php

declare(strict_types=1);

namespace App\Modules\Auth\Modules\TrustedDevice\Requests;

use App\Modules\Auth\Modules\TrustedDevice\Concerns\HasPasswordConfirmation;
use Illuminate\Foundation\Http\FormRequest;

class TrustedDeviceDestroyAllRequest extends FormRequest
{
    use HasPasswordConfirmation;
}
