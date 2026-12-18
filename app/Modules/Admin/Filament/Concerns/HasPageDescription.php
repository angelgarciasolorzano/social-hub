<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use Illuminate\Support\HtmlString;

/**
 * Builds the description under the title of a page, in a smaller letter than Filament's subheading.
 */
trait HasPageDescription
{
    protected static function pageDescription(string $description): HtmlString
    {
        return new HtmlString('<span class="block text-sm">'.e($description).'</span>');
    }
}
