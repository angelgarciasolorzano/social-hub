<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\Health\Facades\Health;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Tests\TestCase;

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);

    Health::clearChecks()->checks([
        new class extends Check
        {
            public function run(): Result
            {
                return Result::make()->ok();
            }
        },
    ]);
});

it('shows the health page and its navigation to a monitoring reader', function (AdminRole $adminRole): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, $adminRole)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(HealthCheckResults::getUrl(isAbsolute: false))
        ->assertOk()
        ->assertSeeText('Health');
})->with([AdminRole::AdminMonitoringReader, AdminRole::AdminMonitoringOperator]);

it('puts the health page in the administration group in the panel language', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    expect(HealthCheckResults::getNavigationGroup())->toBe('Administración')
        ->and(HealthCheckResults::getNavigationLabel())->toBe('Salud');
});

it('forbids the health page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(HealthCheckResults::getUrl(isAbsolute: false))->assertForbidden();
});

it('lets a monitoring operator run the checks from the page', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringOperator);

    Livewire::test(HealthCheckResults::class)->call('refresh')->assertOk();

    expect(HealthCheckResultHistoryItem::query()->count())->toBe(1);
});

it('forbids a monitoring reader from running the checks', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);

    Livewire::test(HealthCheckResults::class)->call('refresh')->assertForbidden();

    expect(HealthCheckResultHistoryItem::query()->exists())->toBeFalse();
});

it('names the checks in the panel language', function (string $locale, string $expectedLabel): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale($locale);

    expect(HealthCheckResults::checkLabel(new StoredCheckResult(name: 'UsedDiskSpace', label: 'Used Disk Space')))
        ->toBe($expectedLabel);
})->with([
    'English' => ['en', 'Disk space'],
    'Spanish' => ['es', 'Espacio en disco'],
]);

it('keeps the stored label of a check without a translation', function (): void {
    expect(HealthCheckResults::checkLabel(new StoredCheckResult(name: 'CustomCheck', label: 'Custom check')))
        ->toBe('Custom check');
});

it('shows the translated names on the page cards', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    HealthCheckResultHistoryItem::query()->create([
        'check_name' => 'Database',
        'check_label' => 'Database',
        'status' => 'ok',
        'notification_message' => '',
        'short_summary' => 'Ok',
        'meta' => [],
        'ended_at' => now(),
        'batch' => 'translated-labels-run',
    ]);

    Livewire::test(HealthCheckResults::class)->assertSeeText('Base de datos');
});

it('translates the fixed summaries and messages and keeps the ones with numbers or no translation', function (string $group, string $storedText, string $expectedText): void {
    app()->setLocale('es');

    /** @var 'summaries'|'messages' $group */
    expect(HealthCheckResults::translatedText($group, $storedText))->toBe($expectedText);
})->with([
    'ok summary' => ['summaries', 'Ok', 'Correcto'],
    'two-word summary' => ['summaries', 'Not running', 'Detenido'],
    'percentage summary' => ['summaries', '20%', '20%'],
    'fixed message' => ['messages', 'Horizon is running, but the status is paused.', 'Horizon se está ejecutando, pero está en pausa.'],
    'message with numbers' => ['messages', 'The disk is almost full (93% used).', 'The disk is almost full (93% used).'],
    'empty message' => ['messages', '', ''],
]);

it('shows the summaries and messages on the page cards in the panel language', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    app()->setLocale('es');

    foreach ([
        ['Database', 'ok', 'Ok', ''],
        ['UsedDiskSpace', 'ok', '20%', ''],
        ['Horizon', 'failed', 'Not running', 'Horizon is not running.'],
        ['CustomCheck', 'failed', 'Broken', 'Something custom broke.'],
    ] as [$checkName, $status, $shortSummary, $notificationMessage]) {
        HealthCheckResultHistoryItem::query()->create([
            'check_name' => $checkName,
            'check_label' => $checkName,
            'status' => $status,
            'notification_message' => $notificationMessage,
            'short_summary' => $shortSummary,
            'meta' => [],
            'ended_at' => now(),
            'batch' => 'translated-texts-run',
        ]);
    }

    Livewire::test(HealthCheckResults::class)
        ->assertSeeText(['Correcto', '20%', 'Detenido', 'Horizon no se está ejecutando.', 'CustomCheck', 'Broken', 'Something custom broke.'])
        ->assertDontSeeText('Not running');
});

/**
 * Register a check named Database and store one run of it in the given batch.
 */
function storeLinkedHealthCardRun(string $batch): void
{
    Health::clearChecks()->checks([
        (new class extends Check
        {
            public function run(): Result
            {
                return Result::make()->ok();
            }
        })->name('Database'),
    ]);

    HealthCheckResultHistoryItem::query()->create([
        'check_name' => 'Database',
        'check_label' => 'Database',
        'status' => 'ok',
        'notification_message' => '',
        'short_summary' => 'Ok',
        'meta' => [],
        'ended_at' => now(),
        'batch' => $batch,
    ]);
}

it('links each card of the latest run to the check detail page and keeps the quick view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    storeLinkedHealthCardRun((string) Str::uuid());

    Livewire::test(HealthCheckResults::class)
        ->assertSeeHtml('href="'.ViewHealthCheck::getUrl(['check' => 'Database']).'"')
        ->assertSeeText(['Database', 'View details']);
});

it('leaves the cards of a saved run without the link to the detail page', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader);
    $batch = (string) Str::uuid();
    storeLinkedHealthCardRun($batch);

    Livewire::withQueryParams(['run' => $batch])
        ->test(HealthCheckResults::class)
        ->assertSeeText('Database')
        ->assertDontSeeHtml(ViewHealthCheck::getUrl(['check' => 'Database']));
});
