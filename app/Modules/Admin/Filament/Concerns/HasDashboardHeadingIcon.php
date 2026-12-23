<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use Filament\Support\View\ComponentAttributeBag;
use Illuminate\Support\HtmlString;

use function Filament\Support\generate_icon_html;

/**
 * Builds the heading of a chart or table with an icon before its text, the same size as in a Filament section.
 * Filament's chart and table headings take no icon of their own, but they accept HTML, so the icon and the escaped
 * text go together in one row. The theme (`resources/css/filament/admin/theme.css`) finds the heading by its
 * `admin-heading-with-icon` class and lines the description up with the text.
 */
trait HasDashboardHeadingIcon
{
    /**
     * The icon's classes for each color a heading may take, written whole so the theme's Tailwind build finds them.
     *
     * @var array<'primary'|'danger', string>
     */
    private const array DASHBOARD_HEADING_ICON_CLASSES = [
        'primary' => 'shrink-0 text-primary-500 dark:text-primary-400',
        'danger' => 'shrink-0 text-danger-500 dark:text-danger-400',
    ];

    /**
     * The given heading text, escaped, after the given icon in the given color: the panel's primary color unless the
     * heading warns about something, as the failed jobs do.
     *
     * @param  'primary'|'danger'  $color
     */
    protected static function dashboardHeading(string $heading, Heroicon $icon, string $color = 'primary'): HtmlString
    {
        $iconHtml = generate_icon_html(
            $icon,
            attributes: new ComponentAttributeBag(['class' => self::DASHBOARD_HEADING_ICON_CLASSES[$color]]),
            size: IconSize::Large,
        )?->toHtml() ?? '';

        return new HtmlString('<span class="admin-heading-with-icon flex items-start gap-3">'.$iconHtml.'<span>'.e($heading).'</span></span>');
    }
}
