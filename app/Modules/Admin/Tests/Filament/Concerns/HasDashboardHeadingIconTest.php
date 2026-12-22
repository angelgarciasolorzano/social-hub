<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Pages\Queue\Tables\FailedJobsTable;
use App\Modules\Admin\Filament\Widgets\ContentActivityChart;
use App\Support\Translation\TranslatedText;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/**
 * The heading the concern builds for the given text and icon, through an anonymous class that uses it.
 */
function dashboardHeadingOf(string $heading, Heroicon $heroicon): HtmlString
{
    $widget = new class
    {
        use HasDashboardHeadingIcon;

        public function headingOf(string $heading, Heroicon $heroicon): HtmlString
        {
            return self::dashboardHeading($heading, $heroicon);
        }
    };

    return $widget->headingOf($heading, $heroicon);
}

it('puts the icon before the heading text', function (): void {
    $html = dashboardHeadingOf('Content activity', Heroicon::OutlinedPresentationChartLine)->toHtml();

    expect($html)->toContain('<svg')
        ->toContain('fi-icon')
        ->toContain('<span>Content activity</span>')
        ->toMatch('/<svg.*Content activity/s');
});

it('carries the class the theme uses to line the description up with the text', function (): void {
    expect(dashboardHeadingOf('Content activity', Heroicon::OutlinedUsers)->toHtml())->toContain('class="admin-heading-with-icon ')
        ->and(file_get_contents(resource_path('css/filament/admin/theme.css')))->toContain('.admin-heading-with-icon');
});

it('draws the icon in the primary color unless the heading asks for danger', function (): void {
    expect(dashboardHeadingOf('Content activity', Heroicon::OutlinedUsers)->toHtml())
        ->toContain('text-primary-500 dark:text-primary-400')
        ->not->toContain('text-danger-500');
});

it('gives the failed jobs table its translated heading after a red warning icon', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $testCase->app->setLocale('es');

    expect(FailedJobsTable::heading()->toHtml())
        ->toContain('text-danger-500 dark:text-danger-400')
        ->not->toContain('text-primary-500')
        ->toMatch('/<svg.*'.preg_quote(e(TranslatedText::of('admin/queue.failed_jobs.heading')), '/').'/s');
});

it('escapes the heading text', function (): void {
    expect(dashboardHeadingOf('<b>Bold</b>', Heroicon::OutlinedUsers)->toHtml())
        ->toContain('&lt;b&gt;Bold&lt;/b&gt;')
        ->not->toContain('<b>');
});

it('gives the content activity chart its translated heading with an icon', function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;
    $testCase->app->setLocale('es');

    $heading = (new ContentActivityChart)->getHeading()->toHtml();

    expect($heading)->toContain('<svg')
        ->toContain(e(TranslatedText::of('admin/dashboard.content_activity_chart.heading')));
});
