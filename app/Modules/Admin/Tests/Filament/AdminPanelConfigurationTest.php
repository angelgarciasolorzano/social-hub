<?php

declare(strict_types=1);

use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;

it('warns before leaving a create or edit page of the admin panel with unsaved changes', function (): void {
    expect(AdminFilamentTestContext::adminPanel()->hasUnsavedChangesAlerts())->toBeTrue();
});
