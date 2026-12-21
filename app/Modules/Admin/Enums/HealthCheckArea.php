<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;
use Filament\Support\Icons\Heroicon;

/**
 * The part of the system a health check looks at, which groups the checks of the Health page. The cases are in the
 * order the page shows them.
 */
enum HealthCheckArea: string
{
    case Storage = 'storage';

    case Processes = 'processes';

    case Backups = 'backups';

    case Application = 'application';

    /**
     * The area of a check by its stored name. A check no area names belongs to `Application`.
     */
    public static function forCheck(string $checkName): self
    {
        foreach (self::cases() as $healthCheckArea) {
            if (\in_array($checkName, $healthCheckArea->checkNames(), true)) {
                return $healthCheckArea;
            }
        }

        return self::Application;
    }

    public function label(): string
    {
        return TranslatedText::of('admin/health.areas.'.$this->value);
    }

    public function icon(): Heroicon
    {
        return match ($this) {
            self::Storage => Heroicon::OutlinedCircleStack,
            self::Processes => Heroicon::OutlinedCpuChip,
            self::Backups => Heroicon::OutlinedArchiveBox,
            self::Application => Heroicon::OutlinedWindow,
        };
    }

    /**
     * The names of the area's checks, as `Check::getName()` gives them, in the order the page shows them.
     *
     * @return list<string>
     */
    public function checkNames(): array
    {
        return match ($this) {
            self::Storage => ['Database', 'DatabaseSize', 'DatabaseTableSize', 'UsedDiskSpace'],
            self::Processes => ['Schedule', 'ScheduledTasks', 'Queue', 'Horizon', 'Redis', 'RedisMemoryUsage', 'Cache', 'Reverb'],
            self::Backups => ['Backups'],
            self::Application => ['Environment', 'DebugMode', 'OptimizedApp'],
        };
    }
}
