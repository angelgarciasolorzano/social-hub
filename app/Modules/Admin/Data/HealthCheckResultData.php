<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use App\Modules\Admin\Enums\HealthCheckArea;
use App\Modules\Admin\Enums\HealthCheckStatus;
use Spatie\LaravelData\Data;

/**
 * The result of one health check as the Health page shows it, with its texts already in the panel's language. The
 * summary and the message are empty when the check stored none.
 */
final class HealthCheckResultData extends Data
{
    public function __construct(
        public string $name,
        public string $label,
        public HealthCheckStatus $status,
        public HealthCheckArea $area,
        public string $summary,
        public string $message,
    ) {}
}
