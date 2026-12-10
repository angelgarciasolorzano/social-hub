<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use Filament\Support\Enums\IconSize;
use Filament\Support\Icons\Heroicon;
use Filament\Support\View\ComponentAttributeBag;
use Illuminate\Support\HtmlString;

use function Filament\Support\generate_icon_html;

/**
 * Builds the heading of a dashboard chart or table with an icon before its text. Filament's chart and table headings
 * take no icon of their own, but they accept HTML, so the icon and the escaped text go together in one row.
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
            attributes: new ComponentAttributeBag(['class' => 'shrink-0 text-primary-600 dark:text-primary-400']),
            size: IconSize::Medium,
        )?->toHtml() ?? '';

        return new HtmlString('<span class="inline-flex items-center gap-2">'.$iconHtml.'<span>'.e($heading).'</span></span>');
    }
}
