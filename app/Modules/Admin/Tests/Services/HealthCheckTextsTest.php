<?php

declare(strict_types=1);

use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Services\HealthCheckTexts;
use App\Modules\User\Enums\PreferredLocale;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\EnvironmentCheck;
use Spatie\Health\Checks\Checks\RedisMemoryUsageCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

it('names a check in the panel language and keeps the stored label of an unknown one', function (): void {
    app()->setLocale('es');
    $healthCheckTexts = resolve(HealthCheckTexts::class);

    expect($healthCheckTexts->label('UsedDiskSpace', 'Used Disk Space'))->toBe('Espacio en disco')
        ->and($healthCheckTexts->label('CustomCheck', 'Custom check'))->toBe('Custom check');
});

it('translates the summaries with the numbers in the panel language', function (string $locale, string $storedSummary, string $expectedSummary): void {
    app()->setLocale($locale);

    expect(resolve(HealthCheckTexts::class)->summary($storedSummary))->toBe($expectedSummary);
})->with([
    'fixed text' => ['es', 'Not running', 'Detenido'],
    'memory in Spanish' => ['es', '3.08 MB used', '3,08 MB usados'],
    'memory in English' => ['en', '3.08 MB used', '3.08 MB used'],
    'database size' => ['es', '0.09 GB', '0,09 GB'],
    'percentage' => ['es', '18%', '18 %'],
    'unknown text' => ['es', 'Broken', 'Broken'],
    'empty text' => ['es', '', ''],
]);

it('translates the messages with numbers or names', function (string $storedMessage, string $expectedMessage): void {
    app()->setLocale('es');

    expect(resolve(HealthCheckTexts::class)->message($storedMessage))->toBe($expectedMessage);
})->with([
    'fixed text' => ['Horizon is not running.', 'Horizon no se está ejecutando.'],
    'disk' => ['The disk is almost full (93% used).', 'El disco está casi lleno: 93 % usado.'],
    'Redis over its failure limit' => ['Redis memory usage is 512.5 MB. The fail threshold is 500 MB.', 'Redis usa 512,5 MB de memoria. El límite de fallo es 500 MB.'],
    'Redis over its warning limit' => ['Redis memory usage is 260 MB. The warning threshold is 250 MB.', 'Redis usa 260 MB de memoria. El límite de advertencia es 250 MB.'],
    'database' => ['Database size is 5.2 GB, which is above the threshold of 5 GB', 'La base de datos mide 5,2 GB y pasa su límite de 5 GB.'],
    'one table' => ['This table is too big: `activity_log` (120.5 MB)', 'Esta tabla es demasiado grande: activity_log (120,5 MB).'],
    'several tables' => ['These tables are too big: `activity_log` (120.5 MB), `jobs` (90 MB) and `likes` (80 MB)', 'Estas tablas son demasiado grandes: activity_log (120,5 MB), jobs (90 MB), likes (80 MB).'],
    'scheduler' => ['The last run of the schedule was more than 6.35 minutes ago.', 'El programador de tareas se ejecutó por última vez hace más de 6,35 min.'],
    'debug mode' => ['The debug mode was expected to be `false`, but actually was `true`', 'El modo debug debería estar en false, pero está en true.'],
    'environment' => ['The environment was expected to be `production`, but actually was `local`', 'El entorno debería ser production, pero es local.'],
    'Reverb connection' => ['The broadcasting connection `reverb` does not exist or does not use the `reverb` driver.', 'La conexión reverb no existe o no usa Reverb.'],
    'Reverb setting' => ['The `options.host` of broadcasting connection `reverb` is not set.', 'Falta options.host en la conexión reverb.'],
    'Reverb package' => ['The `pusher/pusher-php-server` package is required to check the Reverb server.', 'Falta el paquete pusher/pusher-php-server, necesario para revisar el servidor de Reverb.'],
    'Reverb credentials' => ['The Reverb server rejected the credentials of broadcasting connection `reverb`.', 'El servidor de Reverb rechazó las credenciales de la conexión reverb.'],
    'Reverb status code' => ['The Reverb server returned an unexpected status code `500`.', 'El servidor de Reverb respondió con un código inesperado: 500.'],
]);

it('keeps the technical detail of a connection error', function (string $storedStart, string $expectedStart): void {
    app()->setLocale('es');
    $error = "SQLSTATE[HY000] [2002] Connection refused\n(Host: `127.0.0.1`, limit: 5.5)";

    expect(resolve(HealthCheckTexts::class)->message("{$storedStart} `{$error}`"))->toBe("{$expectedStart} {$error}");
})->with([
    'database' => ['Could not connect to the database:', 'No se pudo conectar a la base de datos:'],
    'Redis' => ['An exception occurred when connecting to Redis:', 'Ocurrió un error al conectarse a Redis:'],
    'cache' => ['An exception occurred with the application cache:', 'Ocurrió un error con la caché de la aplicación:'],
]);

it('counts the late and the failed tasks without their technical names', function (string $storedMessage, string $expectedMessage): void {
    app()->setLocale('es');

    expect(resolve(HealthCheckTexts::class)->message($storedMessage))->toBe($expectedMessage);
})->with([
    'late' => ['Late: activity-log:purge, backup:monitor, database-backup, failed-jobs-prune, health:summarize-daily, monitoring-history-prune, trusted-devices:purge.', '7 tareas atrasadas.'],
    'failed' => ['Failed: backup:monitor.', '1 tarea fallida.'],
    'both' => ['Late: activity-log:purge. Failed: backup:monitor, horizon:snapshot.', '1 tarea atrasada. 2 tareas fallidas.'],
]);

it('keeps a message that nothing recognizes', function (string $storedMessage): void {
    app()->setLocale('es');

    expect(resolve(HealthCheckTexts::class)->message($storedMessage))->toBe($storedMessage);
})->with([
    'custom' => ['Something custom broke.'],
    'changed by the package' => ['The disk is nearly full (93% used).'],
    'tables without their sizes' => ['These tables are too big: activity_log'],
    'empty' => [''],
]);

it('recognizes what the installed checks write', function (PreferredLocale $preferredLocale): void {
    $healthCheckTexts = resolve(HealthCheckTexts::class);

    MonitoredScheduledTask::query()->create([
        'name' => 'backup:monitor',
        'type' => 'command',
        'cron_expression' => '* * * * *',
        'grace_time_in_minutes' => 5,
        'last_started_at' => now()->subMinute(),
        'last_failed_at' => now()->subMinute(),
    ]);

    $redisMemoryUsageCheck = new class extends RedisMemoryUsageCheck
    {
        protected function getMemoryUsageInMb(): float
        {
            return 12.5;
        }
    };
    $usedDiskSpaceCheck = new class extends UsedDiskSpaceCheck
    {
        protected function getDiskUsagePercentage(): int
        {
            return 95;
        }
    };

    $results = [
        $usedDiskSpaceCheck->run(),
        $redisMemoryUsageCheck->failWhenAboveMb(10)->run(),
        DebugModeCheck::new()->expectedToBe(! config('app.debug'))->run(),
        EnvironmentCheck::new()->expectEnvironment('production')->run(),
        ScheduledTasksCheck::new()->run(),
    ];

    app()->setLocale($preferredLocale->value);

    foreach ($results as $result) {
        $storedMessage = $result->getNotificationMessage();

        expect($storedMessage)->not->toBeEmpty()
            ->and($healthCheckTexts->message($storedMessage))->not->toBe($storedMessage);
    }
})->with(PreferredLocale::cases());
