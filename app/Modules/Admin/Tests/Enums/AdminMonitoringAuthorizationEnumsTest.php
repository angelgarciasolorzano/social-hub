<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\AdminRole;

test('monitoring RBAC values retain their public identifiers', function (): void {
    expect([
        AdminPermission::AdminMonitoringView->value,
        AdminPermission::AdminMonitoringRunChecks->value,
        AdminRole::AdminMonitoringReader->value,
        AdminRole::AdminMonitoringOperator->value,
    ])->toBe([
        'admin.monitoring.view',
        'admin.monitoring.runChecks',
        'admin-monitoring-reader',
        'admin-monitoring-operator',
    ]);
});

test('running the health checks needs the monitoring view', function (): void {
    expect(AdminPermission::AdminMonitoringRunChecks->requires())->toBe([AdminPermission::AdminMonitoringView])
        ->and(AdminPermission::AdminMonitoringView->requires())
        ->toBeEmpty()
        ->and(AdminPermission::AdminMonitoringRunChecks->area())->toBe('monitoring');
});

test('unlisted monitoring RBAC values cannot be resolved', function (): void {
    expect([
        AdminPermission::tryFrom('admin.monitoring.manage'),
        AdminRole::tryFrom('admin-monitoring-admin'),
    ])->toBe([null, null]);
});
