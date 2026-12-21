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
     * The given heading text, escaped, after the given icon in the panel's primary color.
     */
    protected static function dashboardHeading(string $heading, Heroicon $icon): HtmlString
    {
        $iconHtml = generate_icon_html(
            $icon,
            attributes: new ComponentAttributeBag(['class' => 'shrink-0 text-primary-500 dark:text-primary-400']),
            size: IconSize::Large,
        )?->toHtml() ?? '';

        return new HtmlString('<span class="admin-heading-with-icon flex items-start gap-3">'.$iconHtml.'<span>'.e($heading).'</span></span>');
    }
}
